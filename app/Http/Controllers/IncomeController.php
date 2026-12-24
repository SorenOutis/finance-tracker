<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Income;
use App\Services\Finance\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IncomeController extends Controller
{
    public function store(Request $request)
    {
        $userId = auth()->id();

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'category' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
        ]);

        $accountId = $validated['account_id'] ?? null;
        $currency = app(CurrencyService::class)->baseCurrency($request->user());
        if ($accountId) {
            $account = Account::where('user_id', $userId)->find($accountId);
            if ($account && $account->currency) {
                $currency = strtoupper($account->currency);
            }
        }

        Income::create([
            'user_id' => $userId,
            'account_id' => $accountId,
            'amount' => $validated['amount'],
            'currency' => $currency,
            'date' => $validated['date'],
            'category' => $validated['category'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()->back();
    }

    public function index()
    {
        return Income::where('user_id', auth()->id())->get();
    }

    public function destroy(Income $income)
    {
        if ($income->user_id !== auth()->id()) {
            abort(403);
        }

        $income->delete();

        return redirect()->back();
    }
}
