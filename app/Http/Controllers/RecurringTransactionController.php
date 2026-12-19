<?php

namespace App\Http\Controllers;

use App\Models\RecurringTransaction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class RecurringTransactionController extends Controller
{
    public function index()
    {
        $bills = RecurringTransaction::where('user_id', auth()->id())
            ->where('type', 'expense')
            ->orderBy('next_due_date', 'asc')
            ->get();

        return Inertia::render('Bills', [
            'bills' => $bills,
        ]);
    }

    public function incomes()
    {
        $incomes = RecurringTransaction::where('user_id', auth()->id())
            ->where('type', 'income')
            ->orderBy('next_due_date', 'asc')
            ->get();

        return Inertia::render('Incomes', [
            'incomes' => $incomes,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'type' => 'required|in:income,expense',
            'category' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
            'frequency' => 'required|in:weekly,monthly,yearly',
            'next_due_date' => 'required|date',
            'color' => 'nullable|string|max:50',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
        ]);

        RecurringTransaction::create([
            'user_id' => auth()->id(),
            ...$validated,
        ]);

        return back();
    }

    public function update(Request $request, RecurringTransaction $recurring_transaction)
    {
        if ($recurring_transaction->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'type' => 'required|in:income,expense',
            'category' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
            'frequency' => 'required|in:weekly,monthly,yearly',
            'next_due_date' => 'required|date',
            'is_active' => 'required|boolean',
            'color' => 'nullable|string|max:50',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
        ]);

        $recurring_transaction->update($validated);

        return back();
    }

    public function destroy(RecurringTransaction $recurring_transaction)
    {
        if ($recurring_transaction->user_id !== auth()->id()) {
            abort(403);
        }

        $recurring_transaction->delete();

        return back();
    }
}
