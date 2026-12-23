<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Expense;
use App\Models\Income;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EnvelopeController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $envelopes = Envelope::where('user_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $accounts = Account::where('user_id', $user->id)
            ->where('is_archived', false)
            ->get(['id', 'name', 'type', 'color']);

        return Inertia::render('Envelopes', [
            'envelopes' => $envelopes,
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'target_amount' => 'required|numeric|min:0',
            'current_amount' => 'nullable|numeric|min:0',
            'color' => 'nullable|string|max:32',
            'icon' => 'nullable|string|max:64',
            'deadline' => 'nullable|date',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
        ]);

        $validated['user_id'] = auth()->id();
        $validated['current_amount'] ??= 0;

        Envelope::create($validated);

        return redirect()->back();
    }

    public function update(Request $request, Envelope $envelope)
    {
        if ($envelope->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'target_amount' => 'required|numeric|min:0',
            'current_amount' => 'nullable|numeric|min:0',
            'color' => 'nullable|string|max:32',
            'icon' => 'nullable|string|max:64',
            'deadline' => 'nullable|date',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
            'is_archived' => 'nullable|boolean',
        ]);

        $envelope->update($validated);

        return redirect()->back();
    }

    public function destroy(Envelope $envelope)
    {
        if ($envelope->user_id !== auth()->id()) {
            abort(403);
        }

        $envelope->delete();

        return redirect()->back();
    }

    public function allocate(Request $request, Envelope $envelope)
    {
        if ($envelope->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'from_account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
        ]);

        $amount = (float) $validated['amount'];
        $fromAccountId = $validated['from_account_id'] ?? null;

        DB::transaction(function () use ($envelope, $amount, $fromAccountId) {
            $envelope->increment('current_amount', $amount);

            if ($fromAccountId) {
                $account = Account::where('user_id', auth()->id())->find($fromAccountId);
                Expense::create([
                    'user_id' => auth()->id(),
                    'account_id' => $fromAccountId,
                    'amount' => $amount,
                    'currency' => strtoupper($account?->currency ?: app(\App\Services\Finance\CurrencyService::class)->baseCurrency(auth()->user())),
                    'date' => now()->toDateString(),
                    'category' => 'Savings',
                    'description' => 'Allocated to '.$envelope->name,
                ]);
            }
        });

        return redirect()->back();
    }

    public function withdraw(Request $request, Envelope $envelope)
    {
        if ($envelope->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ]);

        $amount = (float) $validated['amount'];

        if ($amount > $envelope->current_amount) {
            return back()->withErrors(['amount' => 'Insufficient envelope balance.']);
        }

        DB::transaction(function () use ($envelope, $amount) {
            $envelope->decrement('current_amount', $amount);

            if ($envelope->account_id && Account::where('id', $envelope->account_id)->where('user_id', auth()->id())->exists()) {
                $account = Account::where('user_id', auth()->id())->find($envelope->account_id);
                Income::create([
                    'user_id' => auth()->id(),
                    'account_id' => $envelope->account_id,
                    'amount' => $amount,
                    'currency' => strtoupper($account?->currency ?: app(\App\Services\Finance\CurrencyService::class)->baseCurrency(auth()->user())),
                    'date' => now()->toDateString(),
                    'category' => 'Savings',
                    'description' => 'Withdrawn from '.$envelope->name,
                ]);
            }
        });

        return redirect()->back();
    }
}
