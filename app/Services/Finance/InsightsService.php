<?php

namespace App\Services\Finance;

use App\Models\User;
use Carbon\Carbon;

/**
 * Generates explainable spending insights from recorded financial data.
 */
class InsightsService
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly ForecastService $forecasts,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user, ?Carbon $asOf = null, int $limit = 10, ?array $snapshot = null, ?array $forecast = null): array
    {
        $snapshot ??= $this->snapshots->build($user, $asOf);
        $forecast ??= $this->forecasts->forecast($user, 30, $asOf);

        $asOfDate = Carbon::parse($snapshot['as_of'])->startOfDay();
        $insights = [];

        // Month-over-month category changes.
        $increases = collect($snapshot['categories']['changes'])
            ->filter(fn ($row) => $row['change_percent'] !== null
                && $row['change_percent'] >= 10
                && $row['change'] > 0
                && Money::toCents($row['previous']) >= 10000)
            ->sortByDesc('change')
            ->take(2);

        foreach ($increases as $row) {
            $insights[] = [
                'id' => 'category-increase-'.strtolower($row['category']),
                'type' => 'spending_trend',
                'severity' => $row['change_percent'] >= 30 ? 'warning' : 'info',
                'title' => $row['category'].' spending is up '.number_format(abs($row['change_percent']), 0).'%',
                'message' => 'You spent '.Money::format($row['current']).' on '.$row['category'].' this month, compared with '.Money::format($row['previous']).' last month — an increase of '.Money::format($row['change']).'.',
                'metric' => Money::format($row['change']),
                'action_label' => 'View expenses',
                'action_url' => '/expenses',
            ];
        }

        $decreases = collect($snapshot['categories']['changes'])
            ->filter(fn ($row) => $row['change_percent'] !== null
                && $row['change_percent'] <= -10
                && $row['change'] < 0
                && Money::toCents($row['previous']) >= 10000)
            ->sortBy('change')
            ->take(1);

        foreach ($decreases as $row) {
            $insights[] = [
                'id' => 'category-decrease-'.strtolower($row['category']),
                'type' => 'spending_trend',
                'severity' => 'success',
                'title' => $row['category'].' spending is down '.number_format(abs($row['change_percent']), 0).'%',
                'message' => 'You spent '.Money::format($row['current']).' on '.$row['category'].' this month, down from '.Money::format($row['previous']).' last month. That is '.Money::format(abs($row['change'])).' less.',
                'metric' => Money::format(abs($row['change'])),
                'action_label' => 'View expenses',
                'action_url' => '/expenses',
            ];
        }

        // Top spending category.
        $categories = $snapshot['categories']['current'];
        if ($categories !== []) {
            $top = $categories[0];
            if ($top['percentage'] >= 30 && Money::toCents($top['amount']) > 0) {
                $insights[] = [
                    'id' => 'top-category',
                    'type' => 'spending_behavior',
                    'severity' => $top['percentage'] >= 50 ? 'warning' : 'info',
                    'title' => $top['category'].' is your biggest spending category',
                    'message' => $top['category'].' accounts for '.number_format($top['percentage'], 1).'% of your '.$snapshot['month']['label'].' spending ('.Money::format($top['amount']).').',
                    'metric' => number_format($top['percentage'], 1).'%',
                    'action_label' => 'View analytics',
                    'action_url' => '/analytics',
                ];
            }
        }

        // Budget status.
        $budget = $snapshot['budget'];
        if ($budget !== null && $budget['monthly_limit'] > 0) {
            if ($budget['used_percent'] > 100) {
                $insights[] = [
                    'id' => 'budget-over',
                    'type' => 'budget',
                    'severity' => 'danger',
                    'title' => 'You are over your monthly budget',
                    'message' => 'You have spent '.Money::format($budget['spent']).' against a '.Money::format($budget['monthly_limit']).' budget, which is '.number_format($budget['used_percent'] - 100, 1).'% over the limit.',
                    'metric' => Money::format(abs($budget['remaining'])),
                    'action_label' => 'Review budget',
                    'action_url' => '/dashboard',
                ];
            } elseif ($budget['used_percent'] >= 80) {
                $insights[] = [
                    'id' => 'budget-near-limit',
                    'type' => 'budget',
                    'severity' => 'warning',
                    'title' => 'You are approaching your monthly budget',
                    'message' => 'You have used '.number_format($budget['used_percent'], 1).'% of your budget, with '.Money::format(max(0, $budget['remaining'])).' left for the rest of '.$snapshot['month']['label'].'.',
                    'metric' => number_format($budget['used_percent'], 1).'%',
                    'action_label' => 'Review budget',
                    'action_url' => '/dashboard',
                ];
            } else {
                $insights[] = [
                    'id' => 'budget-on-track',
                    'type' => 'budget',
                    'severity' => 'success',
                    'title' => 'You are on track with your budget',
                    'message' => 'You have used '.number_format($budget['used_percent'], 1).'% of your '.Money::format($budget['monthly_limit']).' budget and have '.Money::format(max(0, $budget['remaining'])).' left.',
                    'metric' => number_format($budget['used_percent'], 1).'%',
                    'action_label' => 'Review budget',
                    'action_url' => '/dashboard',
                ];
            }
        } elseif (Money::toCents($snapshot['month']['actual_expense']) > 0) {
            $insights[] = [
                'id' => 'budget-missing',
                'type' => 'budget',
                'severity' => 'info',
                'title' => 'Set a monthly budget to track your limit',
                'message' => 'You have recorded '.Money::format($snapshot['month']['actual_expense']).' in expenses this month, but you do not have a monthly budget yet.',
                'metric' => null,
                'action_label' => 'Set budget',
                'action_url' => '/dashboard',
            ];
        }

        // Savings rate.
        $savingsRate = $snapshot['month']['savings_rate'];
        if ($savingsRate !== null && Money::toCents($snapshot['month']['income']) > 0) {
            if ($savingsRate < 0) {
                $insights[] = [
                    'id' => 'savings-negative',
                    'type' => 'savings',
                    'severity' => 'danger',
                    'title' => 'Spending is higher than income this month',
                    'message' => 'You spent '.Money::format($snapshot['month']['expense']).' against '.Money::format($snapshot['month']['income']).' of income in '.$snapshot['month']['label'].'.',
                    'metric' => number_format($savingsRate, 1).'%',
                    'action_label' => 'View expenses',
                    'action_url' => '/expenses',
                ];
            } elseif ($savingsRate < 10) {
                $insights[] = [
                    'id' => 'savings-low',
                    'type' => 'savings',
                    'severity' => 'warning',
                    'title' => 'Your savings rate is '.number_format($savingsRate, 1).'%',
                    'message' => 'You kept '.Money::format($snapshot['month']['net']).' of '.Money::format($snapshot['month']['income']).' income in '.$snapshot['month']['label'].'. A common target is 20%.',
                    'metric' => number_format($savingsRate, 1).'%',
                    'action_label' => 'Open simulator',
                    'action_url' => '/simulator',
                ];
            } elseif ($savingsRate >= 20) {
                $insights[] = [
                    'id' => 'savings-strong',
                    'type' => 'savings',
                    'severity' => 'success',
                    'title' => 'You are saving '.number_format($savingsRate, 1).'% of your income',
                    'message' => 'You kept '.Money::format($snapshot['month']['net']).' of '.Money::format($snapshot['month']['income']).' income in '.$snapshot['month']['label'].'.',
                    'metric' => number_format($savingsRate, 1).'%',
                    'action_label' => 'Open copilot',
                    'action_url' => '/copilot',
                ];
            }
        }

        // Recurring payments.
        $recurringExpenses = array_values(array_filter($snapshot['recurring'], fn ($row) => $row['type'] === 'expense'));
        if (count($recurringExpenses) >= 2 && Money::toCents($snapshot['recurring_expense_monthly']) > 0) {
            $insights[] = [
                'id' => 'recurring-total',
                'type' => 'recurring',
                'severity' => 'info',
                'title' => 'Your recurring payments total '.Money::format($snapshot['recurring_expense_monthly']).' per month',
                'message' => count($recurringExpenses).' active recurring payments add up to '.Money::format($snapshot['recurring_expense_monthly']).' per month. Review them to find subscriptions you no longer need.',
                'metric' => Money::format($snapshot['recurring_expense_monthly']),
                'action_label' => 'View bills',
                'action_url' => '/bills',
            ];
        }

        // Unusual large transactions in the last 30 days.
        $windowStart = $asOfDate->copy()->subDays(29)->toDateString();
        $recentExpenses = array_values(array_filter($snapshot['recent_transactions'], fn ($tx) => $tx['type'] === 'expense' && $tx['date'] >= $windowStart));
        if (count($recentExpenses) >= 4) {
            $amountsCents = array_map(fn ($tx) => Money::toCents($tx['amount']), $recentExpenses);
            $count = count($amountsCents);
            $mean = array_sum($amountsCents) / $count;
            $variance = array_sum(array_map(fn ($value) => ($value - $mean) ** 2, $amountsCents)) / $count;
            $threshold = max($mean + 2 * sqrt($variance), $mean * 1.5);

            $unusual = array_values(array_filter(
                $recentExpenses,
                fn ($tx) => Money::toCents($tx['amount']) > $threshold && Money::toCents($tx['amount']) >= 50000
            ));
            usort($unusual, fn ($a, $b) => Money::toCents($b['amount']) <=> Money::toCents($a['amount']));

            if ($unusual !== []) {
                $top = $unusual[0];
                $label = $top['category'] ?: 'Uncategorized';
                $insights[] = [
                    'id' => 'unusual-'.$top['id'],
                    'type' => 'unusual_transaction',
                    'severity' => 'warning',
                    'title' => 'Unusual expense: '.Money::format($top['amount']),
                    'message' => 'Your '.Money::format($top['amount']).' expense in '.$label.' on '.Carbon::parse($top['date'])->format('M j').' is much higher than your typical expense of about '.Money::format(Money::fromCents((int) round($mean))).' over the last 30 days.',
                    'metric' => Money::format($top['amount']),
                    'action_label' => 'View expenses',
                    'action_url' => '/expenses',
                    'transactions' => array_slice($unusual, 0, 3),
                ];
            }
        }

        // Possible duplicate transactions.
        $duplicates = [];
        foreach ($recentExpenses as $i => $first) {
            foreach ($recentExpenses as $j => $second) {
                if ($j <= $i) {
                    continue;
                }
                if (($first['category'] ?: 'Uncategorized') !== ($second['category'] ?: 'Uncategorized')) {
                    continue;
                }
                if (Money::toCents($first['amount']) !== Money::toCents($second['amount'])) {
                    continue;
                }
                $dayDiff = abs(Carbon::parse($first['date'])->diffInDays(Carbon::parse($second['date'])));
                if ($dayDiff <= 3 && Money::toCents($first['amount']) >= 10000) {
                    $duplicates = [$first, $second];
                    break 2;
                }
            }
        }
        if ($duplicates !== []) {
            $insights[] = [
                'id' => 'possible-duplicate-'.$duplicates[0]['id'].'-'.$duplicates[1]['id'],
                'type' => 'duplicate',
                'severity' => 'info',
                'title' => 'Possible duplicate transaction',
                'message' => 'Two '.($duplicates[0]['category'] ?: 'Uncategorized').' expenses of '.Money::format($duplicates[0]['amount']).' were recorded on '.Carbon::parse($duplicates[0]['date'])->format('M j').' and '.Carbon::parse($duplicates[1]['date'])->format('M j').'. Check that both are correct.',
                'metric' => Money::format($duplicates[0]['amount']),
                'action_label' => 'Review expenses',
                'action_url' => '/expenses',
                'transactions' => $duplicates,
            ];
        }

        // Frequent small purchases.
        $small = array_values(array_filter($recentExpenses, fn ($tx) => Money::toCents($tx['amount']) <= 25000));
        if (count($small) >= 5) {
            $smallByCategory = [];
            foreach ($small as $tx) {
                $key = $tx['category'] ?: 'Uncategorized';
                $smallByCategory[$key]['count'] = ($smallByCategory[$key]['count'] ?? 0) + 1;
                $smallByCategory[$key]['total'] = ($smallByCategory[$key]['total'] ?? 0) + Money::toCents($tx['amount']);
            }
            uasort($smallByCategory, fn ($a, $b) => $a['total'] <=> $b['total']);
            $name = array_key_first($smallByCategory);
            $group = $smallByCategory[$name];
            if ($group['count'] >= 5) {
                $insights[] = [
                    'id' => 'small-purchases-'.strtolower($name),
                    'type' => 'frequent_small_purchases',
                    'severity' => 'info',
                    'title' => 'Frequent small purchases in '.$name,
                    'message' => 'You made '.$group['count'].' small purchases (₱250 or less) in '.$name.' over the last 30 days, totaling '.Money::format(Money::fromCents($group['total'])).'.',
                    'metric' => Money::format(Money::fromCents($group['total'])),
                    'action_label' => 'View expenses',
                    'action_url' => '/expenses',
                ];
            }
        }

        // Savings goals.
        foreach ($snapshot['goals'] as $goal) {
            if ($goal['progress_percent'] >= 100) {
                $insights[] = [
                    'id' => 'goal-complete-'.$goal['id'],
                    'type' => 'goal',
                    'severity' => 'success',
                    'title' => 'Goal reached: '.$goal['name'],
                    'message' => 'You have saved '.Money::format($goal['current_amount']).' toward your '.Money::format($goal['target_amount']).' target.',
                    'metric' => '100%',
                    'action_label' => 'View dashboard',
                    'action_url' => '/dashboard',
                ];
            } elseif ($goal['deadline'] && $goal['required_monthly'] !== null) {
                $severity = $goal['on_track'] === false ? 'warning' : 'info';
                $insights[] = [
                    'id' => 'goal-required-'.$goal['id'],
                    'type' => 'goal',
                    'severity' => $severity,
                    'title' => 'Save '.Money::format($goal['required_monthly']).' per month for '.$goal['name'],
                    'message' => 'You have '.Money::format($goal['remaining']).' left to reach your '.Money::format($goal['target_amount']).' goal by '.Carbon::parse($goal['deadline'])->format('M j, Y').'.'
                        .($goal['on_track'] === false && $goal['projected_completion']
                            ? ' At your current monthly net, the projected completion is '.Carbon::parse($goal['projected_completion'])->format('M j, Y').'.'
                            : ''),
                    'metric' => Money::format($goal['required_monthly']).'/mo',
                    'action_label' => 'Open simulator',
                    'action_url' => '/simulator',
                ];
            }
        }

        // Forecast risk.
        if ($forecast['negative_balance_dates'] !== []) {
            $firstNegative = $forecast['negative_balance_dates'][0];
            $insights[] = [
                'id' => 'forecast-negative',
                'type' => 'forecast',
                'severity' => 'danger',
                'title' => 'Projected negative balance on '.Carbon::parse($firstNegative)->format('M j'),
                'message' => 'With your current recurring bills and spending pattern, your balance may drop below '.Money::format(0).' around '.Carbon::parse($firstNegative)->format('M j, Y').'. The lowest projected balance is '.Money::format($forecast['lowest_balance']).'.',
                'metric' => Money::format($forecast['lowest_balance']),
                'action_label' => 'View forecast',
                'action_url' => '/forecast',
            ];
        } elseif ($forecast['has_sufficient_data']) {
            $insights[] = [
                'id' => 'forecast-stable',
                'type' => 'forecast',
                'severity' => $forecast['risk'] === 'medium' ? 'warning' : 'success',
                'title' => $forecast['risk'] === 'medium'
                    ? 'Projected balance may decrease over the next '.$forecast['days'].' days'
                    : 'Your projected balance stays positive for the next '.$forecast['days'].' days',
                'message' => 'Projected balance on '.Carbon::parse($forecast['as_of'])->addDays($forecast['days'])->format('M j, Y').' is '.Money::format($forecast['projected_balance']).'. Expected income is '.Money::format($forecast['expected_income']).' and expected expenses are '.Money::format($forecast['expected_expenses']).'. This is an estimate.',
                'metric' => Money::format($forecast['projected_balance']),
                'action_label' => 'View forecast',
                'action_url' => '/forecast',
            ];
        }

        // Upcoming bills next 7 days.
        $weekEnd = $asOfDate->copy()->addDays(7)->toDateString();
        $dueSoon = array_filter($forecast['upcoming_obligations'], fn ($item) => $item['date'] <= $weekEnd);
        if ($dueSoon !== []) {
            $dueTotal = array_sum(array_map(fn ($item) => Money::toCents($item['amount']), $dueSoon));
            $first = array_values($dueSoon)[0];
            $insights[] = [
                'id' => 'bills-due-soon',
                'type' => 'upcoming_bills',
                'severity' => 'info',
                'title' => Money::format(Money::fromCents($dueTotal)).' in bills due in the next 7 days',
                'message' => 'Next up: '.$first['name'].' ('.Money::format($first['amount']).') on '.Carbon::parse($first['date'])->format('M j').'.',
                'metric' => Money::format(Money::fromCents($dueTotal)),
                'action_label' => 'View bills',
                'action_url' => '/bills',
            ];
        }

        $severityOrder = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];
        usort($insights, fn ($a, $b) => ($severityOrder[$a['severity']] ?? 9) <=> ($severityOrder[$b['severity']] ?? 9));

        return array_slice($insights, 0, $limit);
    }
}
