<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Finance\DebtService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\InsightsService;
use Carbon\Carbon;

/**
 * Retrieves only the financial context needed to answer a question.
 * Financial data is aggregated; the full transaction history is never sent.
 */
class FinancialContextService
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly ForecastService $forecasts,
        private readonly InsightsService $insights,
        private readonly DebtService $debts,
    ) {}

    /**
     * @return array{context: array<string, mixed>, used: array<int, string>, snapshot: array<string, mixed>, forecast: array<string, mixed>}
     */
    public function retrieve(User $user, string $question, ?Carbon $asOf = null): array
    {
        $snapshot = $this->snapshots->build($user, $asOf);
        $forecast = $this->forecasts->forecast($user, 30, $asOf);
        $asOfDate = Carbon::parse($snapshot['as_of']);
        $q = strtolower($question);

        $has = fn (array $keywords) => collect($keywords)->contains(fn ($keyword) => str_contains($q, $keyword));

        $context = [
            'as_of' => $snapshot['as_of'],
            'currency' => 'PHP',
            'overview' => [
                'total_wallet_balance' => $snapshot['balance']['total'],
                'month' => $snapshot['month']['label'],
                'month_income' => $snapshot['month']['income'],
                'month_expenses' => $snapshot['month']['expense'],
                'month_net' => $snapshot['month']['net'],
                'savings_rate_percent' => $snapshot['month']['savings_rate'],
                'net_worth' => $snapshot['net_worth'],
            ],
            'top_insights' => array_map(fn ($insight) => [
                'title' => $insight['title'],
                'message' => $insight['message'],
                'severity' => $insight['severity'],
            ], array_slice($this->insights->forUser($user, $asOf, 4, $snapshot, $forecast), 0, 4)),
        ];
        $used = ['overview', 'top_insights'];

        if ($has(['spend', 'spent', 'spending', 'category', 'most of my money', 'where does', 'going'])) {
            $context['spending'] = [
                'this_month_by_category' => array_slice($snapshot['categories']['current'], 0, 6),
                'month_over_month_changes' => array_slice($snapshot['categories']['changes'], 0, 6),
                'previous_month_expenses' => $snapshot['previous_month']['actual_expense'],
            ];
            $used[] = 'spending';
        }

        if ($has(['save', 'saved', 'saving', 'goal', 'goals', 'emergency', 'keep'])) {
            $context['savings'] = [
                'this_month_saved' => $snapshot['month']['net'],
                'savings_rate_percent' => $snapshot['month']['savings_rate'],
                'goals' => array_map(fn ($goal) => [
                    'name' => $goal['name'],
                    'target' => $goal['target_amount'],
                    'current' => $goal['current_amount'],
                    'remaining' => $goal['remaining'],
                    'progress_percent' => $goal['progress_percent'],
                    'deadline' => $goal['deadline'],
                    'required_monthly' => $goal['required_monthly'],
                    'projected_completion' => $goal['projected_completion'],
                    'on_track' => $goal['on_track'],
                ], $snapshot['goals']),
            ];
            $used[] = 'savings';
        }

        if ($has(['afford', 'buy', 'purchase', 'worth', 'can i', 'should i buy'])) {
            $budget = $snapshot['budget'];
            $daysLeft = max(1, $asOfDate->daysInMonth - $asOfDate->day + 1);
            $context['affordability'] = [
                'total_wallet_balance' => $snapshot['balance']['total'],
                'projected_balance_30_days' => $forecast['projected_balance'],
                'lowest_projected_balance_30_days' => $forecast['lowest_balance'],
                'budget_remaining' => $budget['remaining'] ?? null,
                'safe_to_spend_per_day' => ($budget && $budget['remaining'] > 0) ? round($budget['remaining'] / $daysLeft, 2) : null,
                'days_left_in_month' => $daysLeft,
                'upcoming_obligations_30_days' => array_slice($forecast['upcoming_obligations'], 0, 10),
            ];
            $used[] = 'affordability';
        }

        if ($has(['budget', 'limit', 'safe to spend', 'left to spend', 'until payday', 'payday'])) {
            $context['budget'] = $snapshot['budget'] ?? ['monthly_limit' => null, 'note' => 'No monthly budget is set.'];
            $context['days_left_in_month'] = max(1, $asOfDate->daysInMonth - $asOfDate->day + 1);
            $used[] = 'budget';
        }

        if ($has(['forecast', 'next week', 'next month', 'future', 'cash flow', 'projected', 'coming days', 'next 30', 'next 7'])) {
            $context['forecast_30_days'] = [
                'starting_balance' => $forecast['starting_balance'],
                'projected_balance' => $forecast['projected_balance'],
                'expected_income' => $forecast['expected_income'],
                'expected_expenses' => $forecast['expected_expenses'],
                'lowest_balance' => $forecast['lowest_balance'],
                'lowest_balance_date' => $forecast['lowest_balance_date'],
                'negative_balance_dates' => $forecast['negative_balance_dates'],
                'risk' => $forecast['risk'],
                'has_sufficient_data' => $forecast['has_sufficient_data'],
                'assumptions' => $forecast['assumptions'],
            ];
            $used[] = 'forecast_30_days';
        }

        if ($has(['bill', 'bills', 'due', 'recurring', 'subscription', 'subscriptions', 'rent'])) {
            $context['recurring'] = [
                'monthly_recurring_income' => $snapshot['recurring_income_monthly'],
                'monthly_recurring_expenses' => $snapshot['recurring_expense_monthly'],
                'items' => $snapshot['recurring'],
                'upcoming_obligations_30_days' => array_slice($forecast['upcoming_obligations'], 0, 15),
            ];
            $used[] = 'recurring';
        }

        if ($has(['debt', 'debts', 'loan', 'loans', 'interest', 'credit card', 'pay off', 'liability'])) {
            $context['debts'] = [
                'liabilities' => $snapshot['liabilities'],
                'comparison' => $this->debts->compare($user),
            ];
            $used[] = 'debts';
        }

        if ($has(['why', 'increase', 'increased', 'decrease', 'decreased', 'compare', 'last month', 'change', 'higher'])) {
            $context['comparison'] = [
                'this_month' => [
                    'label' => $snapshot['month']['label'],
                    'actual_income' => $snapshot['month']['actual_income'],
                    'actual_expenses' => $snapshot['month']['actual_expense'],
                ],
                'previous_month' => [
                    'label' => $snapshot['previous_month']['label'],
                    'actual_income' => $snapshot['previous_month']['actual_income'],
                    'actual_expenses' => $snapshot['previous_month']['actual_expense'],
                ],
                'category_changes' => $snapshot['categories']['changes'],
            ];
            $used[] = 'comparison';
        }

        if ($has(['income', 'salary', 'earn', 'earning', 'earned', 'paycheck'])) {
            $context['income'] = [
                'this_month_income' => $snapshot['month']['income'],
                'recurring_income_monthly' => $snapshot['recurring_income_monthly'],
                'recurring_income_items' => array_values(array_filter($snapshot['recurring'], fn ($row) => $row['type'] === 'income')),
                'ytd_income' => $snapshot['ytd']['income'],
            ];
            $used[] = 'income';
        }

        $context['forecast_summary'] ??= $this->compactForecast($forecast);

        return [
            'context' => $context,
            'used' => array_values(array_unique($used)),
            'snapshot' => $snapshot,
            'forecast' => $forecast,
        ];
    }

    /**
     * @param  array<string, mixed>  $forecast
     * @return array<string, mixed>
     */
    private function compactForecast(array $forecast): array
    {
        return [
            'projected_balance' => $forecast['projected_balance'],
            'expected_income' => $forecast['expected_income'],
            'expected_expenses' => $forecast['expected_expenses'],
            'risk' => $forecast['risk'],
            'negative_balance_dates' => $forecast['negative_balance_dates'],
            'has_sufficient_data' => $forecast['has_sufficient_data'],
        ];
    }
}
