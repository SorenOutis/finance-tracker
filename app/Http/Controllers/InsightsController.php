<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\AiConfigService;
use App\Services\Finance\FinancialIntelligenceEngine;
use App\Services\Finance\LocalClock;
use App\Services\Finance\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;

class InsightsController extends Controller
{
    public function __construct(
        private readonly FinancialIntelligenceEngine $engine,
        private readonly AiConfigService $aiConfig,
    ) {}

    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $asOf = LocalClock::now();
        $overview = $this->engine->overview($user, $asOf, 20, 30);
        $snapshot = $overview['snapshot'];
        $forecast = $overview['forecast'];
        $payday = $overview['payday'];

        return Inertia::render('Intelligence', [
            'insights' => $overview['insights'],
            'recommendations' => $overview['recommendations'],
            'month' => $snapshot['month'],
            'categories' => $snapshot['categories']['current'],
            'categoryChanges' => $snapshot['categories']['changes'],
            'recurringExpenseMonthly' => $snapshot['recurring_expense_monthly'],
            'goals' => $snapshot['goals'],
            'payday' => $payday,
            'dataQuality' => $snapshot['data_quality'],
            'forecastSummary' => Arr::only($forecast, [
                'days',
                'projected_balance',
                'expected_income',
                'expected_expenses',
                'fixed_expenses',
                'variable_expenses',
                'lowest_balance',
                'lowest_balance_date',
                'negative_balance_dates',
                'risk',
                'confidence',
                'confidence_label',
                'has_sufficient_data',
            ]),
            'hasHistory' => $snapshot['stats']['has_transaction_history'],
            'aiEnabled' => $this->aiConfig->isConfigured($user),
            'currency' => [
                'code' => $snapshot['currency'],
                'symbol' => Money::symbol($snapshot['currency']),
                'decimals' => Money::decimals($snapshot['currency']),
            ],
        ]);
    }
}
