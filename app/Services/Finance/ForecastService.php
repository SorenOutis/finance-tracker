<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Expense;
use App\Models\PaydaySchedule;
use App\Models\RecurringTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Projects cash flow from verified balances, scheduled recurring items,
 * payday schedules, and trailing non-recurring spending.
 * Projections are estimates only.
 */
class ForecastService
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly CurrencyService $currency,
    ) {}

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>
     */
    public function forecast(User $user, int $days = 30, ?Carbon $asOf = null, ?array $snapshot = null): array
    {
        $days = max(1, min(365, $days));
        $snapshot ??= $this->snapshots->build($user, $asOf);
        $asOf = Carbon::parse($snapshot['as_of'])->startOfDay();
        $end = $asOf->copy()->addDays($days);
        $base = $this->currency->baseCurrency($user);

        $accountCurrencyMap = Account::where('user_id', $user->id)
            ->pluck('currency', 'id')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->all();
        $missingCurrencies = [];

        $startingCents = (int) $snapshot['balance']['total_cents'];
        $trailingExpenseCents = Money::toCents($snapshot['stats']['trailing_30d_expense']);

        $activeRecurring = RecurringTransaction::where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('next_due_date')
            ->get();

        $recordedRecurringCents = $this->recordedRecurringExpenseCents($user, $activeRecurring, $asOf, $base, $accountCurrencyMap);
        $variablePool = max(0, $trailingExpenseCents - $recordedRecurringCents);
        $variableDailyCents = (int) round($variablePool / 30);

        $paydaySchedules = PaydaySchedule::where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('next_pay_date')
            ->get();
        $usesPaydaySchedules = $paydaySchedules->isNotEmpty();

        /** @var array<string, array<int, array{name:string,type:string,amount_cents:int}>> $events */
        $events = [];

        if ($usesPaydaySchedules) {
            foreach ($paydaySchedules as $schedule) {
                $currencyCode = $accountCurrencyMap[$schedule->account_id] ?? $base;
                $amountBase = $this->currency->convertCents($user, Money::toCents($schedule->amount), $currencyCode, $base);
                if ($amountBase === null) {
                    $missingCurrencies[$currencyCode] = true;

                    continue;
                }
                $occurrences = PaydayCalendar::occurrencesBetween($schedule, $asOf->copy()->addDay(), $end);
                foreach ($occurrences as $date) {
                    $events[$date->toDateString()][] = [
                        'name' => $schedule->name,
                        'type' => 'income',
                        'amount_cents' => $amountBase,
                    ];
                }
            }
        }

        foreach ($activeRecurring as $item) {
            if ($usesPaydaySchedules && $item->type === 'income') {
                continue;
            }

            $currencyCode = $accountCurrencyMap[$item->account_id] ?? $base;
            $amountBase = $this->currency->convertCents($user, Money::toCents($item->amount), $currencyCode, $base);
            if ($amountBase === null) {
                $missingCurrencies[$currencyCode] = true;

                continue;
            }

            $occurrences = RecurringSchedule::occurrencesBetween($item, $asOf->copy()->addDay(), $end);
            foreach ($occurrences as $date) {
                $events[$date->toDateString()][] = [
                    'name' => $item->name,
                    'type' => $item->type,
                    'amount_cents' => $amountBase,
                ];
            }
        }

        $balance = $startingCents;
        $series = [[
            'date' => $asOf->toDateString(),
            'label' => $asOf->format('M j'),
            'balance' => Money::fromCents($startingCents),
            'projected' => true,
        ]];

        $expectedIncome = 0;
        $expectedFixedExpenses = 0;
        $lowestCents = $startingCents;
        $lowestDate = $asOf->toDateString();
        $negativeDates = [];
        $obligations = [];

        for ($day = 1; $day <= $days; $day++) {
            $date = $asOf->copy()->addDays($day);
            $key = $date->toDateString();

            $dayIncome = 0;
            $dayVariableExpense = $variableDailyCents;
            $dayFixedExpense = 0;
            foreach ($events[$key] ?? [] as $event) {
                if ($event['type'] === 'income') {
                    $dayIncome += $event['amount_cents'];
                } else {
                    $dayFixedExpense += $event['amount_cents'];
                    $obligations[] = [
                        'name' => $event['name'],
                        'amount' => Money::fromCents($event['amount_cents']),
                        'date' => $key,
                    ];
                }
            }

            $expectedIncome += $dayIncome;
            $expectedFixedExpenses += $dayFixedExpense;
            $dayExpense = $dayFixedExpense + $dayVariableExpense;
            $balance += $dayIncome - $dayExpense;

            if ($balance < $lowestCents) {
                $lowestCents = $balance;
                $lowestDate = $key;
            }
            if ($balance < 0) {
                $negativeDates[] = $key;
            }

            $series[] = [
                'date' => $key,
                'label' => $date->format('M j'),
                'balance' => Money::fromCents($balance),
                'projected' => true,
            ];
        }

        $expectedVariableExpenses = $variableDailyCents * $days;
        $expectedExpenses = $expectedFixedExpenses + $expectedVariableExpenses;
        $hasSufficientHistory = (bool) $snapshot['stats']['has_sufficient_history'];
        $monthlyRunRateCents = $days > 0 ? (int) round(($expectedExpenses / $days) * 30) : 0;

        if ($negativeDates !== []) {
            $risk = 'high';
        } elseif (! $hasSufficientHistory) {
            $risk = 'low';
        } elseif ($balance < $startingCents || ($monthlyRunRateCents > 0 && $balance < $monthlyRunRateCents)) {
            $risk = 'medium';
        } else {
            $risk = 'low';
        }

        $trailingCount = (int) $snapshot['stats']['trailing_30d_expense_count'];
        if (! $hasSufficientHistory) {
            $confidence = 'low';
        } elseif ($trailingCount >= 10) {
            $confidence = 'high';
        } elseif ($trailingCount > 0) {
            $confidence = 'medium';
        } else {
            $confidence = 'low';
        }
        $confidenceLabel = match ($confidence) {
            'high' => 'High confidence',
            'medium' => 'Medium confidence',
            default => 'Low confidence',
        };

        $previousTrailingCents = Money::toCents($snapshot['stats']['previous_30d_expense'] ?? 0);
        $trendPercent = $previousTrailingCents > 0
            ? round((($trailingExpenseCents - $previousTrailingCents) / $previousTrailingCents) * 100, 1)
            : null;
        $trendDirection = $trendPercent === null
            ? 'unknown'
            : ($trendPercent >= 15 ? 'increasing' : ($trendPercent <= -15 ? 'decreasing' : 'stable'));
        $unusualMonth = $previousTrailingCents > 0 && $trailingExpenseCents > $previousTrailingCents * 1.5;

        $symbol = $this->currency->symbol($base);
        $assumptions = [
            'Starts from your current total wallet balance of '.Money::format($snapshot['balance']['total'], $symbol).' (converted to '.$base.').',
            $usesPaydaySchedules
                ? 'Expected income follows your active payday schedule(s) on their scheduled dates.'
                : 'Includes active recurring income and bills on their scheduled due dates.',
            'Fixed expenses are scheduled recurring bills. Non-recurring daily spending is estimated at '.Money::format(Money::fromCents($variableDailyCents), $symbol).' per day from the last 30 days of recorded expenses after removing recorded bills.',
            'One-time transactions you have not recorded yet are not included. Projections are estimates, not guarantees.',
        ];
        if (! $hasSufficientHistory) {
            $assumptions[] = 'Limited spending history is available, so the forecast may change as you record more transactions.';
        }
        if ($unusualMonth) {
            $assumptions[] = 'Spending in the last 30 days is much higher than the previous 30 days, so the variable spending estimate may be overstated.';
        }
        if ($missingCurrencies !== []) {
            $assumptions[] = 'Some scheduled items in '.implode(', ', array_keys($missingCurrencies)).' were excluded because no exchange rate to '.$base.' is set.';
        }

        return [
            'days' => $days,
            'as_of' => $asOf->toDateString(),
            'currency' => $base,
            'starting_balance' => Money::fromCents($startingCents),
            'projected_balance' => Money::fromCents($balance),
            'expected_income' => Money::fromCents($expectedIncome),
            'expected_expenses' => Money::fromCents($expectedExpenses),
            'fixed_expenses' => Money::fromCents($expectedFixedExpenses),
            'variable_expenses' => Money::fromCents($expectedVariableExpenses),
            'lowest_balance' => Money::fromCents($lowestCents),
            'lowest_balance_date' => $lowestDate,
            'negative_balance_dates' => array_slice($negativeDates, 0, 10),
            'shortfall_dates' => array_slice($negativeDates, 0, 10),
            'risk' => $risk,
            'confidence' => $confidence,
            'confidence_label' => $confidenceLabel,
            'has_sufficient_data' => $hasSufficientHistory,
            'daily_variable_spend' => Money::fromCents($variableDailyCents),
            'uses_payday_schedules' => $usesPaydaySchedules,
            'spending_trend' => [
                'percent' => $trendPercent,
                'direction' => $trendDirection,
                'unusual_month' => $unusualMonth,
                'previous_30d_expense' => Money::fromCents($previousTrailingCents),
                'trailing_30d_expense' => Money::fromCents($trailingExpenseCents),
            ],
            'upcoming_obligations' => array_slice($obligations, 0, 20),
            'series' => $series,
            'assumptions' => $assumptions,
            'missing_rates' => array_keys($missingCurrencies),
        ];
    }

    /**
     * Sum recorded expenses in the trailing 30 days that match an active recurring bill.
     *
     * Expenses posted by this app carry recurring_transaction_id and are matched by
     * that reliable source link. Legacy/unlinked expenses use a conservative fallback:
     * the converted amount must match; the category must match when the bill has one;
     * a bill without a category requires a name match in the description; and when a
     * description is present it must contain the bill name. Ambiguous unlinked rows are
     * left in variable spending instead of being offset.
     *
     * @param  Collection<int, RecurringTransaction>  $activeRecurring
     * @param  array<int, string>  $accountCurrencyMap
     */
    private function recordedRecurringExpenseCents(User $user, Collection $activeRecurring, Carbon $asOf, string $base, array $accountCurrencyMap): int
    {
        $recurringExpenses = $activeRecurring
            ->where('type', 'expense')
            ->filter(fn (RecurringTransaction $item): bool => Money::toCents($item->amount) > 0)
            ->keyBy('id');

        if ($recurringExpenses->isEmpty()) {
            return 0;
        }

        $trailingStart = $asOf->copy()->subDays(29);
        $recordedExpenses = Expense::where('user_id', $user->id)
            ->whereBetween('date', [$trailingStart->copy()->startOfDay(), $asOf->copy()->endOfDay()])
            ->get(['id', 'amount', 'category', 'description', 'account_id', 'currency', 'recurring_transaction_id']);

        $matchedCents = 0;
        foreach ($recordedExpenses as $expense) {
            $currencyCode = strtoupper(trim((string) ($expense->currency ?: '')));
            if ($currencyCode === '') {
                $currencyCode = $accountCurrencyMap[$expense->account_id] ?? $base;
            }
            $expenseCents = $this->currency->convertCents($user, Money::toCents($expense->amount), $currencyCode, $base);
            if ($expenseCents === null) {
                continue;
            }

            if ($expense->recurring_transaction_id !== null) {
                if ($recurringExpenses->has((int) $expense->recurring_transaction_id)) {
                    $matchedCents += $expenseCents;
                }

                continue;
            }

            $expenseCategory = strtolower(trim((string) ($expense->category ?? '')));
            $expenseDescription = $this->normaliseRecurringName((string) ($expense->description ?? ''));
            $candidates = [];

            foreach ($recurringExpenses as $item) {
                $itemCurrency = $accountCurrencyMap[$item->account_id] ?? $base;
                $itemCents = $this->currency->convertCents($user, Money::toCents($item->amount), $itemCurrency, $base);
                if ($itemCents === null || $itemCents !== $expenseCents) {
                    continue;
                }

                $itemCategory = strtolower(trim((string) ($item->category ?? '')));
                if ($itemCategory !== '' && $itemCategory !== $expenseCategory) {
                    continue;
                }

                $itemName = $this->normaliseRecurringName((string) ($item->name ?? ''));
                $nameMatches = $itemName !== ''
                    && $expenseDescription !== ''
                    && str_contains(' '.$expenseDescription.' ', ' '.$itemName.' ');

                if ($expenseDescription !== '') {
                    if (! $nameMatches) {
                        continue;
                    }
                    $candidates[] = ['name_length' => strlen($itemName)];
                } elseif ($itemCategory !== '') {
                    $candidates[] = ['name_length' => 0];
                }
            }

            if ($candidates === []) {
                continue;
            }

            $maxLength = max(array_column($candidates, 'name_length'));
            if ($maxLength === 0) {
                if (count($candidates) === 1) {
                    $matchedCents += $expenseCents;
                }

                continue;
            }

            $best = array_filter($candidates, fn (array $candidate): bool => $candidate['name_length'] === $maxLength);
            if (count($best) === 1) {
                $matchedCents += $expenseCents;
            }
        }

        return $matchedCents;
    }

    private function normaliseRecurringName(string $value): string
    {
        $value = strtolower(trim($value));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $value));
    }

    /**
     * Compact summary for dashboard and copilot context.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>
     */
    public function summary(User $user, int $days = 30, ?Carbon $asOf = null, ?array $snapshot = null): array
    {
        $forecast = $this->forecast($user, $days, $asOf, $snapshot);

        return [
            'days' => $forecast['days'],
            'projected_balance' => $forecast['projected_balance'],
            'expected_income' => $forecast['expected_income'],
            'expected_expenses' => $forecast['expected_expenses'],
            'fixed_expenses' => $forecast['fixed_expenses'],
            'variable_expenses' => $forecast['variable_expenses'],
            'lowest_balance' => $forecast['lowest_balance'],
            'lowest_balance_date' => $forecast['lowest_balance_date'],
            'negative_balance_dates' => $forecast['negative_balance_dates'],
            'shortfall_dates' => $forecast['shortfall_dates'],
            'risk' => $forecast['risk'],
            'confidence' => $forecast['confidence'],
            'confidence_label' => $forecast['confidence_label'],
            'has_sufficient_data' => $forecast['has_sufficient_data'],
            'uses_payday_schedules' => $forecast['uses_payday_schedules'],
        ];
    }
}
