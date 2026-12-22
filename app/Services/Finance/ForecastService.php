<?php

namespace App\Services\Finance;

use App\Models\RecurringTransaction;
use App\Models\User;
use Carbon\Carbon;

/**
 * Projects cash flow from verified balances, scheduled recurring items,
 * and trailing non-recurring spending. Projections are estimates only.
 */
class ForecastService
{
    public function __construct(private readonly FinancialSnapshotService $snapshots) {}

    /**
     * @return array<string, mixed>
     */
    public function forecast(User $user, int $days = 30, ?Carbon $asOf = null): array
    {
        $days = max(1, min(365, $days));
        $snapshot = $this->snapshots->build($user, $asOf);
        $asOf = Carbon::parse($snapshot['as_of'])->startOfDay();
        $end = $asOf->copy()->addDays($days);

        $startingCents = (int) $snapshot['balance']['total_cents'];
        $recurringExpenseMonthlyCents = Money::toCents($snapshot['recurring_expense_monthly']);
        $trailingExpenseCents = Money::toCents($snapshot['stats']['trailing_30d_expense']);
        $variablePool = max(0, $trailingExpenseCents - $recurringExpenseMonthlyCents);
        $variableDailyCents = (int) round($variablePool / 30);

        $activeRecurring = RecurringTransaction::where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('next_due_date')
            ->get();

        /** @var array<string, array<int, array{name:string,type:string,amount_cents:int}>> $events */
        $events = [];
        foreach ($activeRecurring as $item) {
            $occurrences = RecurringSchedule::occurrencesBetween($item, $asOf->copy()->addDay(), $end);
            foreach ($occurrences as $date) {
                $events[$date->toDateString()][] = [
                    'name' => $item->name,
                    'type' => $item->type,
                    'amount_cents' => Money::toCents($item->amount),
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
        $expectedExpenses = 0;
        $lowestCents = $startingCents;
        $lowestDate = $asOf->toDateString();
        $negativeDates = [];
        $obligations = [];

        for ($day = 1; $day <= $days; $day++) {
            $date = $asOf->copy()->addDays($day);
            $key = $date->toDateString();

            $dayIncome = 0;
            $dayExpense = $variableDailyCents;
            foreach ($events[$key] ?? [] as $event) {
                if ($event['type'] === 'income') {
                    $dayIncome += $event['amount_cents'];
                } else {
                    $dayExpense += $event['amount_cents'];
                    $obligations[] = [
                        'name' => $event['name'],
                        'amount' => Money::fromCents($event['amount_cents']),
                        'date' => $key,
                    ];
                }
            }

            $expectedIncome += $dayIncome;
            $expectedExpenses += $dayExpense;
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

        $hasSufficientHistory = (bool) $snapshot['stats']['has_sufficient_history'];
        $monthlyRunRateCents = $expectedExpenses > 0 ? (int) round(($expectedExpenses / $days) * 30) : 0;

        if ($negativeDates !== []) {
            $risk = 'high';
        } elseif (! $hasSufficientHistory) {
            $risk = 'low';
        } elseif ($balance < $startingCents || ($monthlyRunRateCents > 0 && $balance < $monthlyRunRateCents)) {
            $risk = 'medium';
        } else {
            $risk = 'low';
        }

        $assumptions = [
            'Starts from your current total wallet balance of '.Money::format($snapshot['balance']['total']).'.',
            'Includes active recurring income and bills on their scheduled due dates.',
            'Non-recurring daily spending is estimated at '.Money::format(Money::fromCents($variableDailyCents)).' per day from the last 30 days of recorded expenses.',
            'One-time transactions you have not recorded yet are not included. Projections are estimates, not guarantees.',
        ];
        if (! $hasSufficientHistory) {
            $assumptions[] = 'Limited spending history is available, so the forecast may change as you record more transactions.';
        }

        return [
            'days' => $days,
            'as_of' => $asOf->toDateString(),
            'starting_balance' => Money::fromCents($startingCents),
            'projected_balance' => Money::fromCents($balance),
            'expected_income' => Money::fromCents($expectedIncome),
            'expected_expenses' => Money::fromCents($expectedExpenses),
            'lowest_balance' => Money::fromCents($lowestCents),
            'lowest_balance_date' => $lowestDate,
            'negative_balance_dates' => array_slice($negativeDates, 0, 10),
            'risk' => $risk,
            'has_sufficient_data' => $hasSufficientHistory,
            'daily_variable_spend' => Money::fromCents($variableDailyCents),
            'upcoming_obligations' => array_slice($obligations, 0, 20),
            'series' => $series,
            'assumptions' => $assumptions,
        ];
    }

    /**
     * Compact summary for dashboard and copilot context.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, int $days = 30, ?Carbon $asOf = null): array
    {
        $forecast = $this->forecast($user, $days, $asOf);

        return [
            'days' => $forecast['days'],
            'projected_balance' => $forecast['projected_balance'],
            'expected_income' => $forecast['expected_income'],
            'expected_expenses' => $forecast['expected_expenses'],
            'lowest_balance' => $forecast['lowest_balance'],
            'lowest_balance_date' => $forecast['lowest_balance_date'],
            'negative_balance_dates' => $forecast['negative_balance_dates'],
            'risk' => $forecast['risk'],
            'has_sufficient_data' => $forecast['has_sufficient_data'],
        ];
    }
}
