<?php

namespace App\Services\Finance;

use App\Models\User;
use Carbon\Carbon;

/**
 * Hypothetical what-if scenarios. Results are clearly separate from real records.
 */
class SimulationService
{
    public function __construct(private readonly FinancialSnapshotService $snapshots) {}

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    public function simulate(User $user, array $inputs, ?Carbon $asOf = null): array
    {
        $snapshot = $this->snapshots->build($user, $asOf);
        $asOfDate = Carbon::parse($snapshot['as_of'])->startOfDay();

        $months = max(1, min(60, (int) ($inputs['months'] ?? 12)));
        $monthlySavingsCents = Money::toCents($inputs['monthly_savings'] ?? 0);
        $incomeChangePercent = (float) ($inputs['income_change_percent'] ?? 0);
        $expenseChangePercent = (float) ($inputs['expense_change_percent'] ?? 0);
        $oneTimePurchaseCents = Money::toCents($inputs['one_time_purchase'] ?? 0);
        $extraDebtPaymentCents = Money::toCents($inputs['extra_debt_payment'] ?? 0);
        $categoryCutCents = Money::toCents($inputs['category_cut'] ?? 0);
        $categoryCutName = trim((string) ($inputs['category_cut_category'] ?? ''));

        $startingCents = (int) $snapshot['balance']['total_cents'];
        $baseIncomeCents = Money::toCents($snapshot['month']['projected_income']);
        $baseExpenseCents = Money::toCents($snapshot['month']['projected_expense']);
        $symbol = Money::symbol($user->base_currency ?? 'PHP');

        // A category cut cannot exceed what was actually recorded in that
        // category this month - otherwise the scenario invents savings.
        $requestedCategoryCutCents = $categoryCutCents;
        if ($categoryCutName !== '') {
            $categorySpentCents = 0;
            foreach ($snapshot['categories']['current'] as $category) {
                if (strcasecmp((string) $category['category'], $categoryCutName) === 0) {
                    $categorySpentCents = Money::toCents($category['amount']);
                    break;
                }
            }
            $categoryCutCents = max(0, min($categoryCutCents, $categorySpentCents));
        }
        $categoryCutClamped = $categoryCutCents < $requestedCategoryCutCents;

        $baseline = $this->run($startingCents, $baseIncomeCents, $baseExpenseCents, 0, 0, 0, 0, 0, 0, $months, $asOfDate);
        $scenario = $this->run(
            $startingCents,
            $baseIncomeCents,
            $baseExpenseCents,
            $incomeChangePercent,
            $expenseChangePercent,
            $monthlySavingsCents,
            $oneTimePurchaseCents,
            $extraDebtPaymentCents,
            $categoryCutCents,
            $months,
            $asOfDate,
        );

        $summary = [
            'starting_balance' => Money::fromCents($startingCents),
            'baseline_final_balance' => Money::fromCents($baseline['final_cents']),
            'scenario_final_balance' => Money::fromCents($scenario['final_cents']),
            'difference' => Money::fromCents($scenario['final_cents'] - $baseline['final_cents']),
            'total_months' => $months,
            'negative_months' => $scenario['negative_months'],
            'lowest_balance' => Money::fromCents($scenario['lowest_cents']),
            'monthly_income' => Money::fromCents((int) round($baseIncomeCents * (1 + $incomeChangePercent / 100))),
            'monthly_expenses' => Money::fromCents(
                max(0, (int) round($baseExpenseCents * (1 + $expenseChangePercent / 100)) - $monthlySavingsCents - $categoryCutCents) + $extraDebtPaymentCents
            ),
            'one_time_purchase' => Money::fromCents($oneTimePurchaseCents),
            'extra_debt_payment' => Money::fromCents($extraDebtPaymentCents),
            'category_cut' => Money::fromCents($categoryCutCents),
            'category_cut_category' => $categoryCutName !== '' ? $categoryCutName : null,
        ];

        $assumptions = [
            'This is a hypothetical simulation and does not change your recorded finances.',
            'Monthly income starts at '.Money::format($snapshot['month']['projected_income'], $symbol).' and monthly expenses at '.Money::format($snapshot['month']['projected_expense'], $symbol).' (actual recorded transactions plus scheduled recurring items still due in '.$snapshot['month']['label'].').',
            'Results assume the same income, expenses, and adjustments every month for '.$months.' month'.($months === 1 ? '' : 's').'.',
            'All amounts are converted to '.($snapshot['currency'] ?? 'PHP').'.',
        ];
        if ($categoryCutClamped) {
            $assumptions[] = 'The '.$categoryCutName.' cut is capped at this month\'s recorded spending ('.Money::format(Money::fromCents($categoryCutCents), $symbol).').';
        }

        return [
            'inputs' => [
                'months' => $months,
                'monthly_savings' => Money::fromCents($monthlySavingsCents),
                'income_change_percent' => $incomeChangePercent,
                'expense_change_percent' => $expenseChangePercent,
                'one_time_purchase' => Money::fromCents($oneTimePurchaseCents),
                'extra_debt_payment' => Money::fromCents($extraDebtPaymentCents),
                'category_cut' => Money::fromCents($categoryCutCents),
                'category_cut_category' => $categoryCutName !== '' ? $categoryCutName : null,
            ],
            'series' => $scenario['series'],
            'baseline_series' => $baseline['series'],
            'summary' => $summary,
            'assumptions' => $assumptions,
            'is_simulation' => true,
        ];
    }

    /**
     * @return array{final_cents:int, lowest_cents:int, negative_months:int, series:array<int, array<string, mixed>>}
     */
    private function run(
        int $startingCents,
        int $baseIncomeCents,
        int $baseExpenseCents,
        float $incomeChangePercent,
        float $expenseChangePercent,
        int $monthlySavingsCents,
        int $oneTimePurchaseCents,
        int $extraDebtPaymentCents,
        int $categoryCutCents,
        int $months,
        Carbon $asOf,
    ): array {
        $income = (int) round($baseIncomeCents * (1 + $incomeChangePercent / 100));
        $expense = max(0, (int) round($baseExpenseCents * (1 + $expenseChangePercent / 100)) - $monthlySavingsCents - $categoryCutCents) + $extraDebtPaymentCents;

        $balance = $startingCents;
        $lowest = $startingCents;
        $negativeMonths = 0;

        $series = [[
            'month' => 0,
            'label' => $asOf->format('M'),
            'balance' => Money::fromCents($balance),
        ]];

        for ($month = 1; $month <= $months; $month++) {
            $balance += $income - $expense;
            if ($month === 1 && $oneTimePurchaseCents > 0) {
                $balance -= $oneTimePurchaseCents;
            }

            if ($balance < $lowest) {
                $lowest = $balance;
            }
            if ($balance < 0) {
                $negativeMonths++;
            }

            $series[] = [
                'month' => $month,
                'label' => $asOf->copy()->addMonthsNoOverflow($month)->format('M'),
                'balance' => Money::fromCents($balance),
            ];
        }

        return [
            'final_cents' => $balance,
            'lowest_cents' => $lowest,
            'negative_months' => $negativeMonths,
            'series' => $series,
        ];
    }
}
