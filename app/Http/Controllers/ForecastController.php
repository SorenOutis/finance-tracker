<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Finance\DebtService;
use App\Services\Finance\ForecastService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ForecastController extends Controller
{
    public function __construct(
        private readonly ForecastService $forecasts,
        private readonly DebtService $debts,
    ) {}

    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $requested = (int) $request->query('days', 30);
        $days = in_array($requested, [7, 30, 60, 90], true) ? $requested : 30;
        $extra = max(0, min(10000000, (int) $request->query('extra', 0)));

        $forecast = $this->forecasts->forecast($user, $days, Carbon::now());
        $debt = $this->debts->compare($user, $extra * 100);

        return Inertia::render('Forecast', [
            'forecast' => $forecast,
            'days' => $days,
            'periods' => [7, 30, 60, 90],
            'debt' => $debt,
            'extraPayment' => $extra,
        ]);
    }
}
