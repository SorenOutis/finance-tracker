<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\FinancialGoal;
use App\Models\Income;
use App\Models\Liability;
use App\Models\RecurringTransaction;
use App\Models\User;
use Carbon\Carbon;

/**
 * Builds a verified snapshot of a single user's finances.
 * All persisted figures are converted to integer centavos before arithmetic.
 */
class FinancialSnapshotService
{
    /**
     * @return array<string, mixed>
     */
    public function build(User $user, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ? $asOf->copy() : Carbon::now())->startOfDay();
        $userId = $user->id;

        $monthStart = $asOf->copy()->startOfMonth();
        $monthEnd = $asOf->copy()->endOfMonth();
        $prevStart = $asOf->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $asOf->copy()->subMonthNoOverflow()->endOfMonth();

        $yearStart = $asOf->copy()->startOfYear();

        $incomes = Income::where('user_id', $userId)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderByDesc('date')
            ->get();

        $expenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderByDesc('date')
            ->get();

        $previousExpenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->get(['amount', 'category']);
        $previousIncomes = Income::where('user_id', $userId)
            ->whereBetween('date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->get(['amount']);
        $previousIncomeCents = $this->sumCents($previousIncomes, 'amount');
        $previousExpenseCents = $this->sumCents($previousExpenses, 'amount');

        $recurring = RecurringTransaction::where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('next_due_date')
            ->get();

        $recurringIncomeMonthly = 0;
        $recurringExpenseMonthly = 0;
        $recurringRows = [];
        foreach ($recurring as $item) {
            $monthly = RecurringSchedule::monthlyEquivalentCents($item);
            if ($item->type === 'income') {
                $recurringIncomeMonthly += $monthly;
            } else {
                $recurringExpenseMonthly += $monthly;
            }

            $recurringRows[] = [
                'id' => $item->id,
                'name' => $item->name,
                'amount' => Money::fromCents(Money::toCents($item->amount)),
                'type' => $item->type,
                'category' => $item->category,
                'frequency' => $item->frequency,
                'next_due_date' => Carbon::parse($item->next_due_date)->toDateString(),
                'monthly_equivalent' => Money::fromCents($monthly),
            ];
        }

        $actualIncomeCents = $this->sumCents($incomes, 'amount');
        $actualExpenseCents = $this->sumCents($expenses, 'amount');
        $totalIncomeCents = $actualIncomeCents + $recurringIncomeMonthly;
        $totalExpenseCents = $actualExpenseCents + $recurringExpenseMonthly;

        // Accounts and wallet balances.
        $accounts = Account::where('user_id', $userId)
            ->where('is_archived', false)
            ->orderBy('created_at')
            ->get();

        $incomesByAccount = Income::where('user_id', $userId)
            ->whereNotNull('account_id')
            ->selectRaw('account_id, SUM(amount) as total')
            ->groupBy('account_id')
            ->pluck('total', 'account_id');
        $expensesByAccount = Expense::where('user_id', $userId)
            ->whereNotNull('account_id')
            ->selectRaw('account_id, SUM(amount) as total')
            ->groupBy('account_id')
            ->pluck('total', 'account_id');

        $totalBalanceCents = 0;
        $accountRows = [];
        foreach ($accounts as $account) {
            $accountIn = Money::toCents($incomesByAccount[$account->id] ?? 0);
            $accountOut = Money::toCents($expensesByAccount[$account->id] ?? 0);
            $balance = Money::toCents($account->initial_balance) + $accountIn - $accountOut;
            $totalBalanceCents += $balance;

            $accountRows[] = [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'currency' => $account->currency,
                'balance' => Money::fromCents($balance),
            ];
        }

        // Assets, liabilities, and net worth.
        $assets = Asset::where('user_id', $userId)->get(['id', 'name', 'amount', 'type']);
        $liabilities = Liability::where('user_id', $userId)->get(['id', 'name', 'amount', 'type', 'interest_rate', 'minimum_payment']);

        $totalAssetsCents = $this->sumCents($assets, 'amount');
        $totalLiabilitiesCents = $this->sumCents($liabilities, 'amount');

        // Category comparisons (actual recorded expenses only).
        $currentCategories = [];
        foreach ($expenses as $expense) {
            $key = $expense->category ?: 'Uncategorized';
            $currentCategories[$key] = ($currentCategories[$key] ?? 0) + Money::toCents($expense->amount);
        }
        $previousCategories = [];
        foreach ($previousExpenses as $expense) {
            $key = $expense->category ?: 'Uncategorized';
            $previousCategories[$key] = ($previousCategories[$key] ?? 0) + Money::toCents($expense->amount);
        }

        $categoryChanges = [];
        foreach (array_unique(array_merge(array_keys($currentCategories), array_keys($previousCategories))) as $category) {
            $current = $currentCategories[$category] ?? 0;
            $previous = $previousCategories[$category] ?? 0;
            $categoryChanges[] = [
                'category' => $category,
                'current' => Money::fromCents($current),
                'previous' => Money::fromCents($previous),
                'change' => Money::fromCents($current - $previous),
                'change_percent' => $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null,
            ];
        }
        usort($categoryChanges, fn ($a, $b) => $b['current'] <=> $a['current']);

        $currentCategoryList = [];
        foreach ($currentCategories as $category => $cents) {
            $currentCategoryList[] = [
                'category' => $category,
                'amount' => Money::fromCents($cents),
                'percentage' => $actualExpenseCents > 0 ? round(($cents / $actualExpenseCents) * 100, 1) : 0,
            ];
        }
        usort($currentCategoryList, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        // Budget.
        $budget = Budget::where('user_id', $userId)->first();
        $budgetData = null;
        if ($budget) {
            $limitCents = Money::toCents($budget->monthly_limit);
            $budgetData = [
                'monthly_limit' => Money::fromCents($limitCents),
                'spent' => Money::fromCents($totalExpenseCents),
                'used_percent' => $limitCents > 0 ? round(($totalExpenseCents / $limitCents) * 100, 1) : 0.0,
                'remaining' => Money::fromCents($limitCents - $totalExpenseCents),
            ];
        }

        // Monthly net used for goal projections.
        $monthNetCents = $totalIncomeCents - $totalExpenseCents;

        $goals = FinancialGoal::where('user_id', $userId)->orderByDesc('created_at')->get();
        $goalRows = [];
        foreach ($goals as $goal) {
            $targetCents = Money::toCents($goal->target_amount);
            $currentCents = Money::toCents($goal->current_amount);
            $remainingCents = max(0, $targetCents - $currentCents);

            $monthsLeft = null;
            $requiredMonthly = null;
            if ($goal->deadline && $goal->deadline->copy()->endOfDay()->gte($asOf)) {
                $monthsLeft = max(1, (int) ceil($asOf->diffInMonths($goal->deadline->copy()->endOfMonth(), false)));
                $requiredMonthly = Money::fromCents((int) ceil($remainingCents / $monthsLeft));
            }

            $projectedCompletion = null;
            $onTrack = null;
            if ($remainingCents === 0) {
                $projectedCompletion = $asOf->toDateString();
                $onTrack = true;
            } elseif ($monthNetCents > 0) {
                $monthsNeeded = (int) ceil($remainingCents / $monthNetCents);
                $projected = $asOf->copy()->addMonthsNoOverflow($monthsNeeded);
                $projectedCompletion = $projected->toDateString();
                $onTrack = $goal->deadline ? $projected->lte($goal->deadline) : null;
            }

            $goalRows[] = [
                'id' => $goal->id,
                'name' => $goal->name,
                'target_amount' => Money::fromCents($targetCents),
                'current_amount' => Money::fromCents($currentCents),
                'remaining' => Money::fromCents($remainingCents),
                'progress_percent' => $targetCents > 0 ? round(($currentCents / $targetCents) * 100, 1) : 0.0,
                'deadline' => $goal->deadline?->toDateString(),
                'required_monthly' => $requiredMonthly,
                'projected_completion' => $projectedCompletion,
                'on_track' => $onTrack,
            ];
        }

        // YTD.
        $ytdIncomeCents = Money::toCents(Income::where('user_id', $userId)
            ->whereBetween('date', [$yearStart->toDateString(), $asOf->toDateString()])
            ->sum('amount'));
        $ytdExpenseCents = Money::toCents(Expense::where('user_id', $userId)
            ->whereBetween('date', [$yearStart->toDateString(), $asOf->toDateString()])
            ->sum('amount'));

        // Recent transactions (last 90 days, capped).
        $historyStart = $asOf->copy()->subDays(90)->toDateString();
        $recentIncomes = Income::where('user_id', $userId)
            ->whereBetween('date', [$historyStart, $asOf->toDateString()])
            ->orderByDesc('date')
            ->limit(60)
            ->get();
        $recentExpenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$historyStart, $asOf->toDateString()])
            ->orderByDesc('date')
            ->limit(60)
            ->get();

        $recentTransactions = [];
        foreach ($recentIncomes as $income) {
            $recentTransactions[] = [
                'id' => $income->id,
                'type' => 'income',
                'amount' => Money::fromCents(Money::toCents($income->amount)),
                'date' => Carbon::parse($income->date)->toDateString(),
                'category' => $income->category,
                'description' => $income->description,
            ];
        }
        foreach ($recentExpenses as $expense) {
            $recentTransactions[] = [
                'id' => $expense->id,
                'type' => 'expense',
                'amount' => Money::fromCents(Money::toCents($expense->amount)),
                'date' => Carbon::parse($expense->date)->toDateString(),
                'category' => $expense->category,
                'description' => $expense->description,
            ];
        }
        usort($recentTransactions, fn ($a, $b) => strcmp($b['date'], $a['date']));
        $recentTransactions = array_slice($recentTransactions, 0, 80);

        $trailingStart = $asOf->copy()->subDays(29)->toDateString();
        $trailingExpenseCents = Money::toCents(Expense::where('user_id', $userId)
            ->whereBetween('date', [$trailingStart, $asOf->toDateString()])
            ->sum('amount'));
        $trailingCount = Expense::where('user_id', $userId)
            ->whereBetween('date', [$trailingStart, $asOf->toDateString()])
            ->count();

        $transactionCount = $incomes->count() + $expenses->count();

        return [
            'as_of' => $asOf->toDateString(),
            'currency' => 'PHP',
            'balance' => [
                'total' => Money::fromCents($totalBalanceCents),
                'total_cents' => $totalBalanceCents,
                'accounts' => $accountRows,
            ],
            'month' => [
                'start' => $monthStart->toDateString(),
                'end' => $monthEnd->toDateString(),
                'label' => $asOf->format('F Y'),
                'income' => Money::fromCents($totalIncomeCents),
                'expense' => Money::fromCents($totalExpenseCents),
                'net' => Money::fromCents($monthNetCents),
                'actual_income' => Money::fromCents($actualIncomeCents),
                'actual_expense' => Money::fromCents($actualExpenseCents),
                'recurring_income' => Money::fromCents($recurringIncomeMonthly),
                'recurring_expense' => Money::fromCents($recurringExpenseMonthly),
                'savings_rate' => $totalIncomeCents > 0 ? round(($monthNetCents / $totalIncomeCents) * 100, 1) : null,
            ],
            'previous_month' => [
                'start' => $prevStart->toDateString(),
                'end' => $prevEnd->toDateString(),
                'label' => $prevStart->format('F Y'),
                'income' => Money::fromCents($previousIncomeCents + $recurringIncomeMonthly),
                'expense' => Money::fromCents($previousExpenseCents + $recurringExpenseMonthly),
                'actual_income' => Money::fromCents($previousIncomeCents),
                'actual_expense' => Money::fromCents($previousExpenseCents),
            ],
            'ytd' => [
                'income' => Money::fromCents($ytdIncomeCents),
                'expense' => Money::fromCents($ytdExpenseCents),
                'net' => Money::fromCents($ytdIncomeCents - $ytdExpenseCents),
            ],
            'categories' => [
                'current' => $currentCategoryList,
                'changes' => $categoryChanges,
            ],
            'budget' => $budgetData,
            'goals' => $goalRows,
            'recurring' => $recurringRows,
            'recurring_income_monthly' => Money::fromCents($recurringIncomeMonthly),
            'recurring_expense_monthly' => Money::fromCents($recurringExpenseMonthly),
            'assets' => $assets->map(fn ($asset) => [
                'id' => $asset->id,
                'name' => $asset->name,
                'amount' => Money::fromCents(Money::toCents($asset->amount)),
                'type' => $asset->type,
            ])->all(),
            'liabilities' => $liabilities->map(fn ($liability) => [
                'id' => $liability->id,
                'name' => $liability->name,
                'amount' => Money::fromCents(Money::toCents($liability->amount)),
                'type' => $liability->type,
                'interest_rate' => $liability->interest_rate !== null ? (float) $liability->interest_rate : null,
                'minimum_payment' => $liability->minimum_payment !== null ? Money::fromCents(Money::toCents($liability->minimum_payment)) : null,
            ])->all(),
            'net_worth' => Money::fromCents($totalAssetsCents - $totalLiabilitiesCents),
            'recent_transactions' => $recentTransactions,
            'stats' => [
                'income_count' => $incomes->count(),
                'expense_count' => $expenses->count(),
                'transaction_count' => $transactionCount,
                'trailing_30d_expense' => Money::fromCents($trailingExpenseCents),
                'trailing_30d_expense_count' => $trailingCount,
                'has_transaction_history' => $recentTransactions !== [],
                'has_sufficient_history' => $trailingCount > 0 || $recurring->isNotEmpty(),
            ],
        ];
    }

    /**
     * @param  iterable<int, object>  $rows
     */
    private function sumCents(iterable $rows, string $column): int
    {
        $total = 0;
        foreach ($rows as $row) {
            $total += Money::toCents($row->{$column});
        }

        return $total;
    }
}
