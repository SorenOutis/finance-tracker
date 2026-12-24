<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Finance\FinancialIntelligenceEngine;
use App\Services\Finance\LocalClock;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Retrieves only the financial context needed to answer a question.
 * Financial data is aggregated and converted to the base currency; the full
 * transaction history is never sent.
 */
class FinancialContextService
{
    public function __construct(private readonly FinancialIntelligenceEngine $engine) {}

    /**
     * @return array{context: array<string, mixed>, used: array<int, string>, snapshot: array<string, mixed>, forecast: array<string, mixed>, payday: array<string, mixed>, recommendations: array<int, array<string, mixed>>, intent: array{primary:string,intents:array<int,string>}, supporting_records: array<int, array<string, mixed>>}
     */
    public function retrieve(User $user, string $question, ?Carbon $asOf = null): array
    {
        $q = strtolower(trim($question));
        $intent = $this->detectIntents($q);
        $wants = fn (string $name): bool => in_array($name, $intent['intents'], true);
        $forecastDays = $wants('forecast') && $wants('forecast') ? $this->detectForecastDays($q) : 30;

        $overview = $this->engine->overview($user, $asOf ?? LocalClock::now(), 4, $forecastDays);
        $snapshot = $overview['snapshot'];
        $forecast = $overview['forecast'];
        $payday = $overview['payday'];
        $insights = $overview['insights'];
        $recommendations = $overview['recommendations'];
        $asOfDate = Carbon::parse($snapshot['as_of']);
        $base = $snapshot['currency'];

        $context = [
            'as_of' => $snapshot['as_of'],
            'currency' => $base,
            'overview' => [
                'total_wallet_balance' => $snapshot['balance']['total'],
                'month' => $snapshot['month']['label'],
                'month_income' => $snapshot['month']['actual_income'],
                'month_expenses' => $snapshot['month']['actual_expense'],
                'month_net' => $snapshot['month']['actual_net'],
                'scheduled_income_remaining' => $snapshot['month']['scheduled_income_remaining'],
                'scheduled_expense_remaining' => $snapshot['month']['scheduled_expense_remaining'],
                'projected_month_net' => $snapshot['month']['projected_net'],
                'savings_rate_percent' => $snapshot['month']['savings_rate'],
                'net_worth' => $snapshot['net_worth'],
                'has_unconverted_balances' => $snapshot['balance']['has_unconverted'],
                'missing_rates' => $snapshot['balance']['missing_rates'],
            ],
            'top_insights' => array_map(fn ($insight) => [
                'title' => $insight['title'],
                'message' => $insight['message'],
                'severity' => $insight['severity'],
                'action' => $insight['action_label'] ?? null,
            ], array_slice($insights, 0, 4)),
            'recommendations' => array_slice($recommendations, 0, 3),
        ];
        $used = ['overview', 'top_insights'];

        if ($wants('spending') || $wants('comparison')) {
            $context['spending'] = [
                'this_month_by_category' => array_slice($snapshot['categories']['current'], 0, 6),
                'month_over_month_changes' => array_slice($snapshot['categories']['changes'], 0, 6),
                'previous_month_expenses' => $snapshot['previous_month']['actual_expense'],
                'note' => 'Only recorded transactions are included; scheduled recurring items are excluded.',
            ];
            $used[] = 'spending';
        }

        if ($wants('savings')) {
            $context['savings'] = [
                'this_month_saved' => $snapshot['month']['actual_net'],
                'savings_rate_percent' => $snapshot['month']['savings_rate'],
                'projected_month_net' => $snapshot['month']['projected_net'],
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

        if ($wants('affordability')) {
            $budget = $snapshot['budget'];
            $daysLeft = max(1, $asOfDate->daysInMonth - $asOfDate->day + 1);
            $safePerDay = $payday['has_schedule'] && $payday['safe_to_spend_per_day'] !== null
                ? $payday['safe_to_spend_per_day']
                : (($budget && $budget['remaining'] > 0) ? round($budget['remaining'] / $daysLeft, 2) : null);

            $context['affordability'] = [
                'total_wallet_balance' => $snapshot['balance']['total'],
                'projected_balance_30_days' => $forecast['projected_balance'],
                'lowest_projected_balance_30_days' => $forecast['lowest_balance'],
                'budget_remaining' => $budget['remaining'] ?? null,
                'safe_to_spend_per_day' => $safePerDay,
                'days_left_in_month' => $daysLeft,
                'upcoming_obligations_30_days' => array_slice($forecast['upcoming_obligations'], 0, 10),
                'next_payday' => $payday['next_payday'] ?? null,
                'safe_to_spend_until_payday' => $payday['safe_to_spend_total'] ?? null,
                'payday_expected_income' => $payday['expected_income'] ?? null,
            ];
            $used[] = 'affordability';
        }

        if ($wants('payday')) {
            $context['payday'] = [
                'has_schedule' => $payday['has_schedule'],
                'source' => $payday['source'],
                'next_payday' => $payday['next_payday'],
                'days_until' => $payday['days_until'],
                'available_balance' => $payday['available_balance'],
                'expected_income' => $payday['expected_income'],
                'obligations_total' => $payday['obligations_total'],
                'obligations_before_payday' => array_slice($payday['obligations_before_payday'], 0, 10),
                'required_savings_before_payday' => $payday['required_savings_before_payday'],
                'buffer' => $payday['buffer'],
                'safe_to_spend_total' => $payday['safe_to_spend_total'],
                'safe_to_spend_per_day' => $payday['safe_to_spend_per_day'],
                'projected_balance_after_payday' => $payday['projected_balance_after_payday'],
                'risk' => $payday['risk'],
                'warnings' => $payday['warnings'],
                'assumptions' => $payday['assumptions'],
            ];
            $used[] = 'payday';
        }

        if ($wants('budget')) {
            $context['budget'] = $snapshot['budget'] ?? ['monthly_limit' => null, 'note' => 'No monthly budget is set.'];
            $context['days_left_in_month'] = max(1, $asOfDate->daysInMonth - $asOfDate->day + 1);
            if ($payday['has_schedule']) {
                $context['safe_to_spend_until_payday'] = [
                    'next_payday' => $payday['next_payday'],
                    'safe_to_spend_per_day' => $payday['safe_to_spend_per_day'],
                    'safe_to_spend_total' => $payday['safe_to_spend_total'],
                ];
            }
            $used[] = 'budget';
        }

        if ($wants('forecast')) {
            $key = 'forecast_'.$forecast['days'].'_days';
            if ($forecast['days'] === 30) {
                $key = 'forecast_30_days';
            }
            $context[$key] = [
                'starting_balance' => $forecast['starting_balance'],
                'projected_balance' => $forecast['projected_balance'],
                'expected_income' => $forecast['expected_income'],
                'expected_expenses' => $forecast['expected_expenses'],
                'fixed_expenses' => $forecast['fixed_expenses'],
                'variable_expenses' => $forecast['variable_expenses'],
                'lowest_balance' => $forecast['lowest_balance'],
                'lowest_balance_date' => $forecast['lowest_balance_date'],
                'negative_balance_dates' => $forecast['negative_balance_dates'],
                'risk' => $forecast['risk'],
                'confidence' => $forecast['confidence'],
                'has_sufficient_data' => $forecast['has_sufficient_data'],
                'spending_trend' => $forecast['spending_trend'],
                'uses_payday_schedules' => $forecast['uses_payday_schedules'],
                'assumptions' => $forecast['assumptions'],
            ];
            $used[] = $key;
        }

        if ($wants('recurring')) {
            $context['recurring'] = [
                'monthly_recurring_income' => $snapshot['recurring_income_monthly'],
                'monthly_recurring_expenses' => $snapshot['recurring_expense_monthly'],
                'items' => $snapshot['recurring'],
                'upcoming_obligations_30_days' => array_slice($forecast['upcoming_obligations'], 0, 15),
            ];
            $used[] = 'recurring';
        }

        if ($wants('debts')) {
            $context['debts'] = [
                'liabilities' => $snapshot['liabilities'],
                'comparison' => $this->engine->debt($user),
            ];
            $used[] = 'debts';
        }

        if ($wants('comparison')) {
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

        if ($wants('income')) {
            $context['income'] = [
                'this_month_income' => $snapshot['month']['actual_income'],
                'recurring_income_monthly' => $snapshot['recurring_income_monthly'],
                'recurring_income_items' => array_values(array_filter($snapshot['recurring'], fn ($row) => $row['type'] === 'income')),
                'ytd_income' => $snapshot['ytd']['income'],
                'scheduled_income_remaining' => $snapshot['month']['scheduled_income_remaining'],
            ];
            $used[] = 'income';
        }

        $context['forecast_summary'] ??= $this->compactForecast($forecast);

        $supportingRecords = $this->supportingRecords($snapshot, $q, $intent);

        return [
            'context' => $context,
            'used' => array_values(array_unique($used)),
            'snapshot' => $snapshot,
            'forecast' => $forecast,
            'payday' => $payday,
            'recommendations' => $recommendations,
            'intent' => $intent,
            'supporting_records' => $supportingRecords,
        ];
    }

    /**
     * @return array{primary:string,intents:array<int,string>}
     */
    private function detectIntents(string $q): array
    {
        $map = [
            'payday' => ['payday', 'safe to spend', 'safely spend', 'until pay', 'before pay', 'next pay', 'salary schedule'],
            'budget' => ['budget', 'left to spend'],
            'affordability' => ['afford', 'buy', 'purchase', 'worth', 'can i', 'should i buy'],
            'spending' => ['spend', 'spent', 'spending', 'category', 'most of my money', 'where does', 'going', 'expense'],
            'savings' => ['save', 'saved', 'saving', 'goal', 'goals', 'emergency', 'keep'],
            'forecast' => ['forecast', 'next week', 'next month', 'future', 'cash flow', 'projected', 'coming days', 'next 30', 'next 7', 'next 60', 'next 90', 'in 60 days', 'in 90 days'],
            'recurring' => ['bill', 'bills', 'due', 'recurring', 'subscription', 'subscriptions', 'rent'],
            'debts' => ['debt', 'debts', 'loan', 'loans', 'interest', 'credit card', 'pay off', 'liability'],
            'comparison' => ['why', 'increase', 'increased', 'decrease', 'decreased', 'compare', 'last month', 'change', 'higher', 'lower'],
            'income' => ['income', 'salary', 'earn', 'earning', 'earned', 'paycheck'],
            'simulation' => ['what if', 'what happens if', 'simulate'],
        ];

        $intents = [];
        foreach ($map as $intent => $keywords) {
            if (Str::contains($q, $keywords)) {
                $intents[] = $intent;
            }
        }

        if ($intents === []) {
            $intents[] = 'overview';
        }

        return [
            'primary' => $intents[0],
            'intents' => array_values(array_unique($intents)),
        ];
    }

    private function detectForecastDays(string $q): int
    {
        if (preg_match('/\b(7|30|60|90)\s*(?:-|\s)?day/', $q, $matches)) {
            return in_array((int) $matches[1], [7, 30, 60, 90], true) ? (int) $matches[1] : 30;
        }
        if (str_contains($q, 'next 7') || str_contains($q, 'next week')) {
            return 7;
        }
        if (str_contains($q, 'next 60') || str_contains($q, '60 day')) {
            return 60;
        }
        if (str_contains($q, 'next 90') || str_contains($q, '90 day')) {
            return 90;
        }

        return 30;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array{primary:string,intents:array<int,string>}  $intent
     * @return array<int, array<string, mixed>>
     */
    private function supportingRecords(array $snapshot, string $q, array $intent): array
    {
        if (
            in_array('payday', $intent['intents'], true)
            || in_array('affordability', $intent['intents'], true)
            || (! in_array('spending', $intent['intents'], true) && ! in_array('comparison', $intent['intents'], true))
        ) {
            return [];
        }

        $records = $snapshot['recent_transactions'] ?? [];
        $categories = array_unique(array_filter(array_merge(
            array_column($snapshot['categories']['current'], 'category'),
            array_column($records, 'category'),
        )));

        $matchedCategory = null;
        foreach ($categories as $category) {
            if ($category && str_contains($q, strtolower((string) $category))) {
                $matchedCategory = $category;
                break;
            }
        }

        if ($matchedCategory !== null) {
            $records = array_values(array_filter(
                $records,
                fn ($row) => strcasecmp((string) ($row['category'] ?? ''), (string) $matchedCategory) === 0
            ));
        }

        $records = array_values(array_filter($records, fn ($row) => ($row['type'] ?? '') === 'expense'));

        return array_map(fn ($row) => [
            'id' => $row['id'],
            'type' => $row['type'],
            'amount' => $row['amount'],
            'currency' => $row['currency'] ?? null,
            'date' => $row['date'],
            'category' => $row['category'],
            'description' => $row['description'],
        ], array_slice($records, 0, 6));
    }

    /**
     * @param  array<string, mixed>  $forecast
     * @return array<string, mixed>
     */
    private function compactForecast(array $forecast): array
    {
        return [
            'days' => $forecast['days'],
            'projected_balance' => $forecast['projected_balance'],
            'expected_income' => $forecast['expected_income'],
            'expected_expenses' => $forecast['expected_expenses'],
            'risk' => $forecast['risk'],
            'confidence' => $forecast['confidence'],
            'negative_balance_dates' => $forecast['negative_balance_dates'],
            'has_sufficient_data' => $forecast['has_sufficient_data'],
        ];
    }
}
