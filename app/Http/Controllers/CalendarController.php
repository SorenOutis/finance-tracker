<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Income;
use App\Models\RecurringTransaction;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $incomes = Income::where('user_id', $user->id)->get();
        $expenses = Expense::where('user_id', $user->id)->get();
        $bills = RecurringTransaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->get();

        $items = collect();

        foreach ($incomes as $income) {
            $items->push([
                'id' => 'income-'.$income->id,
                'type' => 'income',
                'amount' => (float) $income->amount,
                'date' => $income->date->toDateString(),
                'label' => $income->description ?: ($income->category ?: 'Income'),
                'category' => $income->category ?: 'Income',
            ]);
        }

        foreach ($expenses as $expense) {
            $items->push([
                'id' => 'expense-'.$expense->id,
                'type' => 'expense',
                'amount' => (float) $expense->amount,
                'date' => $expense->date->toDateString(),
                'label' => $expense->description ?: ($expense->category ?: 'Expense'),
                'category' => $expense->category ?: 'Expense',
            ]);
        }

        foreach ($bills as $bill) {
            $items->push([
                'id' => 'bill-'.$bill->id,
                'type' => 'bill',
                'amount' => (float) $bill->amount,
                'date' => $bill->next_due_date->toDateString(),
                'label' => $bill->name,
                'category' => $bill->category ?: 'Bill',
            ]);
        }

        $accounts = Account::where('user_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('name')
            ->get(['id', 'name', 'type']);

        return Inertia::render('Calendar', [
            'items' => $items->values(),
            'accounts' => $accounts,
        ]);
    }
}
