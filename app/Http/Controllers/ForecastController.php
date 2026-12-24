<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Finance\CurrencyService;
use App\Services\Finance\DebtService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\LocalClock;
use App\Services\Finance\Money;
use App\Services\Finance\PaydayService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ForecastController extends Controller
{
    public function __construct(
        private readonly ForecastService $forecasts,
        private readonly DebtService $debts,
        private readonly FinancialSnapshotService $snapshots,
        private readonly PaydayService $paydays,
        private readonly CurrencyService $currency,
    ) {}

    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $requested = (int) $request->query('days', 30);
        $days = in_array($requested, [7, 30, 60, 90], true) ? $requested : 30;
        $extra = max(0, min(10000000, (int) $request->query('extra', 0)));

        $asOf = LocalClock::now();
        $snapshot = $this->snapshots->build($user, $asOf);
        $forecast = $this->forecasts->forecast($user, $days, $asOf, $snapshot);
        $debt = $this->debts->compare($user, $extra * 100);
        $payday = $this->paydays->build($user, $asOf, $snapshot);
        $base = $snapshot['currency'];

        return Inertia::render('Forecast', [
            'forecast' => $forecast,
            'days' => $days,
            'periods' => [7, 30, 60, 90],
            'debt' => $debt,
            'extraPayment' => $extra,
            'payday' => [
                'has_schedule' => $payday['has_schedule'],
                'next_payday' => $payday['next_payday'],
                'days_until' => $payday['days_until'],
                'expected_income' => $payday['expected_income'],
                'safe_to_spend_per_day' => $payday['safe_to_spend_per_day'],
                'source' => $payday['source'],
            ],
            'currency' => [
                'code' => $base,
                'symbol' => $this->currency->symbol($base),
                'decimals' => Money::decimals($base),
            ],
        ]);
    }
}
