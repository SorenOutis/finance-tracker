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
 * All persisted figures are converted to integer minor units in the user's
 * base currency before arithmetic. Amounts that cannot be converted are
 * excluded and reported in data_quality instead of being guessed.
 */
class FinancialSnapshotService
{
    public function __construct(private readonly CurrencyService $currency) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ? $asOf->copy() : Carbon::now())->startOfDay();
        $userId = $user->id;
        $base = $this->currency->baseCurrency($user);

        $monthStart = $asOf->copy()->startOfMonth();
        $monthEnd = $asOf->copy()->endOfMonth();
        $prevStart = $asOf->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $asOf->copy()->subMonthNoOverflow()->endOfMonth();
        $yearStart = $asOf->copy()->startOfYear();

        /** @var array<string, bool> $missingCurrencies */
        $missingCurrencies = [];

        $allAccounts = Account::where('user_id', $userId)
            ->orderBy('created_at')
            ->get();
        $accountCurrencyMap = $allAccounts
            ->mapWithKeys(fn (Account $account) => [
                $account->id => strtoupper($account->currency ?: $base),
            ])
            ->all();
        $accounts = $allAccounts->where('is_archived', false)->values();

        $convert = function (float|string|null $amount, string $currency) use ($user, $base, &$missingCurrencies): ?int {
            $cents = Money::toCents($amount);
            $converted = $this->currency->convertCents($user, $cents, $currency, $base);
            if ($converted === null) {
                $missingCurrencies[strtoupper($currency)] = true;

                return null;
            }

            return $converted;
        };

        $resolveCurrency = function (?string $stored, ?int $accountId) use ($accountCurrencyMap, $base): string {
            $code = strtoupper(trim((string) ($stored ?: '')));
            if ($code === '') {
                $code = $accountCurrencyMap[$accountId] ?? $base;
            }

            return $code;
        };

        $incomes = Income::where('user_id', $userId)
            ->whereBetween('date', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->orderByDesc('date')
            ->get();

        $expenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->orderByDesc('date')
            ->get();

        $previousExpenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$prevStart->copy()->startOfDay(), $prevEnd->copy()->endOfDay()])
            ->get(['id', 'amount', 'category', 'account_id', 'currency']);

        $actualIncomeCents = 0;
        $incomeBaseRows = [];
        foreach ($incomes as $income) {
            $currencyCode = $resolveCurrency($income->currency ?? null, $income->account_id);
            $converted = $convert($income->amount, $currencyCode);
            if ($converted === null) {
                continue;
            }
            $actualIncomeCents += $converted;
            $incomeBaseRows[] = [
                'id' => $income->id,
                'amount_cents' => $converted,
                'original_amount' => Money::fromCents(Money::toCents($income->amount)),
                'currency' => $currencyCode,
                'date' => Carbon::parse($income->date)->toDateString(),
                'category' => $income->category,
                'description' => $income->description,
            ];
        }

        $actualExpenseCents = 0;
        $expenseBaseRows = [];
        foreach ($expenses as $expense) {
            $currencyCode = $resolveCurrency($expense->currency ?? null, $expense->account_id);
            $converted = $convert($expense->amount, $currencyCode);
            if ($converted === null) {
                continue;
            }
            $actualExpenseCents += $converted;
            $expenseBaseRows[] = [
                'id' => $expense->id,
                'amount_cents' => $converted,
                'original_amount' => Money::fromCents(Money::toCents($expense->amount)),
                'currency' => $currencyCode,
                'date' => Carbon::parse($expense->date)->toDateString(),
                'category' => $expense->category,
                'description' => $expense->description,
            ];
        }

        $previousExpenseCents = 0;
        $previousCategories = [];
        foreach ($previousExpenses as $expense) {
            $currencyCode = $resolveCurrency($expense->currency ?? null, $expense->account_id);
            $converted = $convert($expense->amount, $currencyCode);
            if ($converted === null) {
                continue;
            }
            $previousExpenseCents += $converted;
            $key = $expense->category ?: 'Uncategorized';
            $previousCategories[$key] = ($previousCategories[$key] ?? 0) + $converted;
        }
        $previousIncomeCents = $this->groupedSum($userId, Income::class, $prevStart, $prevEnd, $user, $accountCurrencyMap, $base, $missingCurrencies);

        $recurring = RecurringTransaction::where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('next_due_date')
            ->get();

        $recurringIncomeMonthly = 0;
        $recurringExpenseMonthly = 0;
        $scheduledRemainingIncome = 0;
        $scheduledRemainingExpense = 0;
        $recurringRows = [];
        foreach ($recurring as $item) {
            $itemCurrency = $accountCurrencyMap[$item->account_id] ?? $base;
            $monthly = RecurringSchedule::monthlyEquivalentCents($item);
            $monthlyBase = $convert(Money::fromCents($monthly), $itemCurrency);
            $itemAmountBase = $convert($item->amount, $itemCurrency);

            if ($monthlyBase !== null) {
                if ($item->type === 'income') {
                    $recurringIncomeMonthly += $monthlyBase;
                } else {
                    $recurringExpenseMonthly += $monthlyBase;
                }
            }

            $remainingCents = 0;
            if ($itemAmountBase !== null) {
                $occurrences = RecurringSchedule::occurrencesBetween($item, $asOf, $monthEnd);
                $remainingCents = count($occurrences) * $itemAmountBase;
                if ($item->type === 'income') {
                    $scheduledRemainingIncome += $remainingCents;
                } else {
                    $scheduledRemainingExpense += $remainingCents;
                }
            }

            $recurringRows[] = [
                'id' => $item->id,
                'name' => $item->name,
                'amount' => $itemAmountBase !== null ? Money::fromCents($itemAmountBase) : null,
                'original_amount' => Money::fromCents(Money::toCents($item->amount)),
                'currency' => $itemCurrency,
                'converted' => $itemAmountBase !== null,
                'type' => $item->type,
                'category' => $item->category,
                'frequency' => $item->frequency,
                'next_due_date' => Carbon::parse($item->next_due_date)->toDateString(),
                'monthly_equivalent' => $monthlyBase !== null ? Money::fromCents($monthlyBase) : null,
            ];
        }

        $projectedIncomeCents = $actualIncomeCents + $scheduledRemainingIncome;
        $projectedExpenseCents = $actualExpenseCents + $scheduledRemainingExpense;
        $monthNetCents = $actualIncomeCents - $actualExpenseCents;
        $projectedNetCents = $projectedIncomeCents - $projectedExpenseCents;

        // Account balances converted safely to the base currency.
        // Amounts are summed in integer minor units to avoid float drift.
        $flowByAccount = [];
        $incomeRows = Income::where('user_id', $userId)
            ->whereNotNull('account_id')
            ->get(['account_id', 'currency', 'amount']);
        foreach ($incomeRows as $incomeRow) {
            $currencyCode = $resolveCurrency($incomeRow->currency, (int) $incomeRow->account_id);
            $flowByAccount[$incomeRow->account_id]['in'][$currencyCode] = ($flowByAccount[$incomeRow->account_id]['in'][$currencyCode] ?? 0) + Money::toCents($incomeRow->amount);
        }
        $expenseRows = Expense::where('user_id', $userId)
            ->whereNotNull('account_id')
            ->get(['account_id', 'currency', 'amount']);
        foreach ($expenseRows as $expenseRow) {
            $currencyCode = $resolveCurrency($expenseRow->currency, (int) $expenseRow->account_id);
            $flowByAccount[$expenseRow->account_id]['out'][$currencyCode] = ($flowByAccount[$expenseRow->account_id]['out'][$currencyCode] ?? 0) + Money::toCents($expenseRow->amount);
        }

        $totalBalanceCents = 0;
        $accountRows = [];
        $unconvertedAccounts = [];
        foreach ($accounts as $account) {
            $accountCurrency = $accountCurrencyMap[$account->id] ?? $base;
            $balance = Money::toCents($account->initial_balance);
            $incomplete = false;

            foreach ($flowByAccount[$account->id]['in'] ?? [] as $txCurrency => $cents) {
                $convertedToAccount = $this->currency->convertCents($user, $cents, $txCurrency, $accountCurrency);
                if ($convertedToAccount === null) {
                    $missingCurrencies[strtoupper($txCurrency)] = true;
                    $incomplete = true;

                    continue;
                }
                $balance += $convertedToAccount;
            }
            foreach ($flowByAccount[$account->id]['out'] ?? [] as $txCurrency => $cents) {
                $convertedToAccount = $this->currency->convertCents($user, $cents, $txCurrency, $accountCurrency);
                if ($convertedToAccount === null) {
                    $missingCurrencies[strtoupper($txCurrency)] = true;
                    $incomplete = true;

                    continue;
                }
                $balance -= $convertedToAccount;
            }

            $balanceBase = $this->currency->convertCents($user, $balance, $accountCurrency, $base);
            if ($balanceBase === null) {
                $missingCurrencies[$accountCurrency] = true;
                $unconvertedAccounts[] = [
                    'id' => $account->id,
                    'name' => $account->name,
                    'currency' => $accountCurrency,
                    'balance' => Money::fromCents($balance),
                ];
            } else {
                $totalBalanceCents += $balanceBase;
            }

            $accountRows[] = [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'currency' => $accountCurrency,
                'balance' => Money::fromCents($balance),
                'balance_base' => $balanceBase !== null ? Money::fromCents($balanceBase) : null,
                'converted' => $balanceBase !== null && ! $incomplete,
                'initial_balance' => Money::fromCents(Money::toCents($account->initial_balance)),
            ];
        }

        // Assets, liabilities, and net worth (stored in base currency).
        $assets = Asset::where('user_id', $userId)->get(['id', 'name', 'amount', 'type']);
        $liabilities = Liability::where('user_id', $userId)->get(['id', 'name', 'amount', 'type', 'interest_rate', 'minimum_payment']);

        $totalAssetsCents = $this->sumCents($assets, 'amount');
        $totalLiabilitiesCents = $this->sumCents($liabilities, 'amount');

        // Category comparisons (actual recorded expenses only, in base currency).
        $currentCategories = [];
        foreach ($expenseBaseRows as $row) {
            $key = $row['category'] ?: 'Uncategorized';
            $currentCategories[$key] = ($currentCategories[$key] ?? 0) + $row['amount_cents'];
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

        // Budget (actual recorded expenses only).
        $budget = Budget::where('user_id', $userId)->first();
        $budgetData = null;
        if ($budget) {
            $limitCents = Money::toCents($budget->monthly_limit);
            $budgetData = [
                'monthly_limit' => Money::fromCents($limitCents),
                'spent' => Money::fromCents($actualExpenseCents),
                'used_percent' => $limitCents > 0 ? round(($actualExpenseCents / $limitCents) * 100, 1) : 0.0,
                'remaining' => Money::fromCents($limitCents - $actualExpenseCents),
            ];
        }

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
            } elseif ($projectedNetCents > 0) {
                $monthsNeeded = (int) ceil($remainingCents / $projectedNetCents);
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

        // Year-to-date (actual recorded only, base currency).
        $ytdIncomeCents = $this->groupedSum($userId, Income::class, $yearStart, $asOf, $user, $accountCurrencyMap, $base, $missingCurrencies);
        $ytdExpenseCents = $this->groupedSum($userId, Expense::class, $yearStart, $asOf, $user, $accountCurrencyMap, $base, $missingCurrencies);

        // Recent transactions (last 90 days, capped).
        $historyStart = $asOf->copy()->subDays(90)->startOfDay();
        $recentIncomes = Income::where('user_id', $userId)
            ->whereBetween('date', [$historyStart, $asOf->copy()->endOfDay()])
            ->orderByDesc('date')
            ->limit(60)
            ->get();
        $recentExpenses = Expense::where('user_id', $userId)
            ->whereBetween('date', [$historyStart, $asOf->copy()->endOfDay()])
            ->orderByDesc('date')
            ->limit(60)
            ->get();

        $recentTransactions = [];
        foreach ($recentIncomes as $income) {
            $currencyCode = $resolveCurrency($income->currency ?? null, $income->account_id);
            $converted = $convert($income->amount, $currencyCode);
            if ($converted === null) {
                continue;
            }
            $recentTransactions[] = [
                'id' => $income->id,
                'type' => 'income',
                'amount' => Money::fromCents($converted),
                'original_amount' => Money::fromCents(Money::toCents($income->amount)),
                'currency' => $currencyCode,
                'date' => Carbon::parse($income->date)->toDateString(),
                'category' => $income->category,
                'description' => $income->description,
            ];
        }
        foreach ($recentExpenses as $expense) {
            $currencyCode = $resolveCurrency($expense->currency ?? null, $expense->account_id);
            $converted = $convert($expense->amount, $currencyCode);
            if ($converted === null) {
                continue;
            }
            $recentTransactions[] = [
                'id' => $expense->id,
                'type' => 'expense',
                'amount' => Money::fromCents($converted),
                'original_amount' => Money::fromCents(Money::toCents($expense->amount)),
                'currency' => $currencyCode,
                'date' => Carbon::parse($expense->date)->toDateString(),
                'category' => $expense->category,
                'description' => $expense->description,
            ];
        }
        usort($recentTransactions, fn ($a, $b) => strcmp($b['date'], $a['date']));
        $recentTransactions = array_slice($recentTransactions, 0, 80);

        $trailingStart = $asOf->copy()->subDays(29);
        $previousTrailingStart = $asOf->copy()->subDays(59);
        $previousTrailingEnd = $asOf->copy()->subDays(30);
        $trailingExpenseCents = $this->groupedSum($userId, Expense::class, $trailingStart, $asOf, $user, $accountCurrencyMap, $base, $missingCurrencies);
        $previousTrailingExpenseCents = $this->groupedSum($userId, Expense::class, $previousTrailingStart, $previousTrailingEnd, $user, $accountCurrencyMap, $base, $missingCurrencies);
        $trailingCount = Expense::where('user_id', $userId)
            ->whereBetween('date', [$trailingStart->copy()->startOfDay(), $asOf->copy()->endOfDay()])
            ->count();

        $transactionCount = $incomes->count() + $expenses->count();
        $missingRateList = array_values(array_map('strval', array_keys(array_filter($missingCurrencies))));
        sort($missingRateList);
        $hasMissingRates = $missingRateList !== [];
        $dataQualityNotes = [];
        if ($hasMissingRates) {
            $dataQualityNotes[] = 'Converted totals exclude amounts in '.implode(', ', $missingRateList).' because no exchange rate to '.$base.' is set.';
        }
        if ($unconvertedAccounts !== []) {
            $dataQualityNotes[] = count($unconvertedAccounts).' wallet balance(s) could not be converted to '.$base.' and are excluded from total balance.';
        }

        return [
            'as_of' => $asOf->toDateString(),
            'currency' => $base,
            'balance' => [
                'total' => Money::fromCents($totalBalanceCents),
                'total_cents' => $totalBalanceCents,
                'currency' => $base,
                'accounts' => $accountRows,
                'has_unconverted' => $unconvertedAccounts !== [] || $hasMissingRates,
                'unconverted_accounts' => $unconvertedAccounts,
                'missing_rates' => $missingRateList,
            ],
            'month' => [
                'start' => $monthStart->toDateString(),
                'end' => $monthEnd->toDateString(),
                'label' => $asOf->format('F Y'),
                'income' => Money::fromCents($actualIncomeCents),
                'expense' => Money::fromCents($actualExpenseCents),
                'net' => Money::fromCents($monthNetCents),
                'actual_income' => Money::fromCents($actualIncomeCents),
                'actual_expense' => Money::fromCents($actualExpenseCents),
                'actual_net' => Money::fromCents($monthNetCents),
                'scheduled_income_remaining' => Money::fromCents($scheduledRemainingIncome),
                'scheduled_expense_remaining' => Money::fromCents($scheduledRemainingExpense),
                'projected_income' => Money::fromCents($projectedIncomeCents),
                'projected_expense' => Money::fromCents($projectedExpenseCents),
                'projected_net' => Money::fromCents($projectedNetCents),
                'recurring_income' => Money::fromCents($recurringIncomeMonthly),
                'recurring_expense' => Money::fromCents($recurringExpenseMonthly),
                'savings_rate' => $actualIncomeCents > 0 ? round(($monthNetCents / $actualIncomeCents) * 100, 1) : null,
                'projected_savings_rate' => $projectedIncomeCents > 0 ? round(($projectedNetCents / $projectedIncomeCents) * 100, 1) : null,
            ],
            'previous_month' => [
                'start' => $prevStart->toDateString(),
                'end' => $prevEnd->toDateString(),
                'label' => $prevStart->format('F Y'),
                'income' => Money::fromCents($previousIncomeCents),
                'expense' => Money::fromCents($previousExpenseCents),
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
                'previous_30d_expense' => Money::fromCents($previousTrailingExpenseCents),
                'trailing_30d_expense_count' => $trailingCount,
                'has_transaction_history' => $recentTransactions !== [],
                'has_sufficient_history' => $trailingCount > 0 || $recurring->isNotEmpty(),
            ],
            'data_quality' => [
                'missing_rates' => $missingRateList,
                'has_missing_rates' => $hasMissingRates,
                'unconverted_accounts' => $unconvertedAccounts,
                'notes' => $dataQualityNotes,
            ],
        ];
    }

    /**
     * Sum a model query between two dates, grouped by account and currency,
     * then convert each group into the user's base currency.
     *
     * @param  class-string<Income|Expense>  $modelClass
     * @param  array<int, string>  $accountCurrencyMap
     * @param  array<string, bool>  $missingCurrencies
     */
    private function groupedSum(
        int $userId,
        string $modelClass,
        Carbon $start,
        Carbon $end,
        User $user,
        array $accountCurrencyMap,
        string $base,
        array &$missingCurrencies,
    ): int {
        $rows = $modelClass::where('user_id', $userId)
            ->whereBetween('date', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->get(['account_id', 'currency', 'amount']);

        /** @var array<string, int> $centsByCurrency */
        $centsByCurrency = [];
        foreach ($rows as $row) {
            $currency = strtoupper(trim((string) ($row->currency ?: '')));
            if ($currency === '') {
                $currency = $accountCurrencyMap[$row->account_id] ?? $base;
            }
            $centsByCurrency[$currency] = ($centsByCurrency[$currency] ?? 0) + Money::toCents($row->amount);
        }

        $total = 0;
        foreach ($centsByCurrency as $currency => $cents) {
            $converted = $this->currency->convertCents($user, $cents, $currency, $base);
            if ($converted === null) {
                $missingCurrencies[$currency] = true;

                continue;
            }
            $total += $converted;
        }

        return $total;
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
