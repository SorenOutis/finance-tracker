<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\FinancialCopilotService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\InsightsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;

class InsightsController extends Controller
{
    public function __construct(
        private readonly InsightsService $insights,
        private readonly FinancialSnapshotService $snapshots,
        private readonly ForecastService $forecasts,
        private readonly FinancialCopilotService $copilot,
    ) {}

    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $asOf = Carbon::now();
        $snapshot = $this->snapshots->build($user, $asOf);
        $forecast = $this->forecasts->forecast($user, 30, $asOf);
        $insightList = $this->insights->forUser($user, $asOf, 20, $snapshot, $forecast);

        return Inertia::render('Intelligence', [
            'insights' => $insightList,
            'month' => $snapshot['month'],
            'categories' => $snapshot['categories']['current'],
            'categoryChanges' => $snapshot['categories']['changes'],
            'recurringExpenseMonthly' => $snapshot['recurring_expense_monthly'],
            'goals' => $snapshot['goals'],
            'forecastSummary' => Arr::only($forecast, [
                'days',
                'projected_balance',
                'expected_income',
                'expected_expenses',
                'lowest_balance',
                'lowest_balance_date',
                'negative_balance_dates',
                'risk',
                'has_sufficient_data',
            ]),
            'hasHistory' => $snapshot['stats']['has_transaction_history'],
            'aiEnabled' => $this->copilot->isAiConfigured(),
        ]);
    }
}
