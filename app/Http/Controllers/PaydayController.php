<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\PaydaySchedule;
use App\Services\Finance\CurrencyService;
use App\Services\Finance\FinancialIntelligenceEngine;
use App\Services\Finance\LocalClock;
use App\Services\Finance\Money;
use App\Services\Finance\PaydayCalendar;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PaydayController extends Controller
{
    public function __construct(
        private readonly FinancialIntelligenceEngine $engine,
        private readonly CurrencyService $currency,
    ) {}

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $asOf = LocalClock::now();
        $overview = $this->engine->overview($user, $asOf, 6, 30);
        $snapshot = $overview['snapshot'];
        $payday = $overview['payday'];
        $base = $snapshot['currency'];

        $accountCurrencyMap = Account::where('user_id', $user->id)
            ->pluck('currency', 'id')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->all();

        $schedules = PaydaySchedule::where('user_id', $user->id)
            ->orderByDesc('is_active')
            ->orderBy('next_pay_date')
            ->get()
            ->map(function (PaydaySchedule $schedule) use ($accountCurrencyMap, $base, $asOf) {
                $next = PaydayCalendar::nextDate($schedule, $asOf->copy());

                return [
                    'id' => $schedule->id,
                    'name' => $schedule->name,
                    'amount' => (float) $schedule->amount,
                    'currency' => $accountCurrencyMap[$schedule->account_id] ?? $base,
                    'frequency' => $schedule->frequency,
                    'next_pay_date' => $schedule->next_pay_date?->toDateString(),
                    'next_occurrence' => $next?->toDateString(),
                    'day_of_month' => $schedule->day_of_month,
                    'second_day_of_month' => $schedule->second_day_of_month,
                    'account_id' => $schedule->account_id,
                    'is_active' => $schedule->is_active,
                    'notes' => $schedule->notes,
                ];
            });

        $accounts = Account::where('user_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('name')
            ->get(['id', 'name', 'currency'])
            ->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'currency' => strtoupper($account->currency ?: $base),
            ]);

        return Inertia::render('Payday', [
            'payday' => $payday,
            'schedules' => $schedules->values(),
            'accounts' => $accounts->values(),
            'minimumCashBuffer' => (float) ($user->minimum_cash_buffer ?? 0),
            'baseCurrency' => $base,
            'recommendations' => $overview['recommendations'],
            'dataQuality' => $snapshot['data_quality'],
            'currency' => [
                'code' => $base,
                'symbol' => $this->currency->symbol($base),
                'decimals' => Money::decimals($base),
            ],
        ]);
    }
}
