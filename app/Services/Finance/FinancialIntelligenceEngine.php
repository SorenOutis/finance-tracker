<?php

namespace App\Services\Finance;

use App\Models\User;
use Carbon\Carbon;

/**
 * Single entry point for verified financial intelligence.
 * Every module (dashboard, copilot, forecast, insights, simulator, payday)
 * reads from this shared pipeline so metrics stay consistent.
 */
class FinancialIntelligenceEngine
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly ForecastService $forecasts,
        private readonly InsightsService $insights,
        private readonly PaydayService $paydays,
        private readonly SimulationService $simulations,
        private readonly DebtService $debts,
        private readonly CurrencyService $currency,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(User $user, ?Carbon $asOf = null, int $insightLimit = 6, int $forecastDays = 30): array
    {
        $snapshot = $this->snapshots->build($user, $asOf);
        $forecast = $this->forecasts->forecast($user, $forecastDays, $asOf, $snapshot);
        $payday = $this->paydays->build($user, $asOf, $snapshot);
        $insights = $this->insights->forUser($user, $asOf, $insightLimit, $snapshot, $forecast, $payday);
        $recommendations = $this->recommendations($snapshot, $forecast, $payday);

        return [
            'as_of' => $snapshot['as_of'],
            'currency' => $this->currency->meta($snapshot['currency']),
            'snapshot' => $snapshot,
            'forecast' => $forecast,
            'payday' => $payday,
            'insights' => $insights,
            'recommendations' => $recommendations,
            'data_quality' => $snapshot['data_quality'],
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $forecast
     * @param  array<string, mixed>  $payday
     * @return array<int, array<string, mixed>>
     */
    public function recommendations(array $snapshot, array $forecast, array $payday): array
    {
        $symbol = Money::symbol($snapshot['currency'] ?? 'PHP');
        $recommendations = [];

        if (($payday['has_schedule'] ?? false) && ($payday['risk'] ?? 'low') === 'high') {
            $recommendations[] = [
                'id' => 'payday-shortfall',
                'severity' => 'danger',
                'title' => 'Reserve money for bills before your next payday',
                'reasoning' => 'Available balance is '.Money::format($payday['available_balance'], $symbol).' and obligations before '.Carbon::parse($payday['next_payday'])->format('M j').' total '.Money::format($payday['obligations_total'], $symbol).'.',
                'action_label' => 'View payday breakdown',
                'action_url' => '/payday',
            ];
        }

        if ($forecast['negative_balance_dates'] !== []) {
            $recommendations[] = [
                'id' => 'forecast-shortfall',
                'severity' => 'danger',
                'title' => 'Your projected balance may become negative on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j'),
                'reasoning' => 'Projected expenses of '.Money::format($forecast['expected_expenses'], $symbol).' plus current spending may exceed expected income of '.Money::format($forecast['expected_income'], $symbol).' in the next '.$forecast['days'].' days.',
                'action_label' => 'Open forecast',
                'action_url' => '/forecast',
            ];
        }

        if (($snapshot['budget']['used_percent'] ?? 0) >= 80) {
            $recommendations[] = [
                'id' => 'budget-review',
                'severity' => ($snapshot['budget']['used_percent'] ?? 0) > 100 ? 'danger' : 'warning',
                'title' => 'Review your monthly budget usage',
                'reasoning' => 'You have used '.number_format($snapshot['budget']['used_percent'], 1).'% of your '.Money::format($snapshot['budget']['monthly_limit'], $symbol).' budget.',
                'action_label' => 'Open dashboard',
                'action_url' => '/dashboard',
            ];
        }

        return $recommendations;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    public function simulate(User $user, array $inputs, ?Carbon $asOf = null): array
    {
        return $this->simulations->simulate($user, $inputs, $asOf);
    }

    /**
     * @return array<string, mixed>
     */
    public function debt(User $user, int $extraPaymentCents = 0): array
    {
        return $this->debts->compare($user, $extraPaymentCents);
    }

    public function currency(): CurrencyService
    {
        return $this->currency;
    }
}
