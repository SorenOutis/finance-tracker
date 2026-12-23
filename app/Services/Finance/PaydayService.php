<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\PaydaySchedule;
use App\Models\RecurringTransaction;
use App\Models\User;
use Carbon\Carbon;

/**
 * Payday Intelligence: answers how much money is safe to spend before the
 * next expected payday using verified balances, schedules, bills, and goals.
 */
class PaydayService
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly CurrencyService $currency,
    ) {}

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>
     */
    public function build(User $user, ?Carbon $asOf = null, ?array $snapshot = null): array
    {
        $snapshot ??= $this->snapshots->build($user, $asOf);
        $asOf = Carbon::parse($snapshot['as_of'])->startOfDay();
        $base = $this->currency->baseCurrency($user);
        $symbol = $this->currency->symbol($base);
        $userId = $user->id;

        $accountCurrencyMap = Account::where('user_id', $userId)
            ->pluck('currency', 'id')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->all();

        $warnings = [];
        $missingCurrencies = [];
        $convert = function (float|string|null $amount, string $currencyCode) use ($user, $base, &$missingCurrencies): ?int {
            $converted = $this->currency->convertCents($user, Money::toCents($amount), $currencyCode, $base);
            if ($converted === null) {
                $missingCurrencies[$currencyCode] = true;

                return null;
            }

            return $converted;
        };

        $availableCents = (int) $snapshot['balance']['total_cents'];
        if (! empty($snapshot['balance']['missing_rates'])) {
            $warnings[] = 'Some balances or transactions in '.implode(', ', $snapshot['balance']['missing_rates']).' are excluded because no exchange rate to '.$base.' is set.';
        }

        $schedules = PaydaySchedule::where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('next_pay_date')
            ->get();

        $nextPayday = null;
        $expectedIncomeCents = 0;
        $nextPaydays = [];
        $source = 'none';

        if ($schedules->isNotEmpty()) {
            $source = 'schedule';
            /** @var array<int, array{date:string,schedule:PaydaySchedule,amount_cents:int,name:string}> $occurrences */
            $occurrences = [];
            foreach ($schedules as $schedule) {
                $currencyCode = $accountCurrencyMap[$schedule->account_id] ?? $base;
                $amountCents = $convert($schedule->amount, $currencyCode);
                if ($amountCents === null) {
                    continue;
                }
                $dates = PaydayCalendar::occurrencesBetween($schedule, $asOf, $asOf->copy()->addYear());
                foreach (array_slice($dates, 0, 8) as $date) {
                    $occurrences[] = [
                        'date' => $date->toDateString(),
                        'schedule' => $schedule,
                        'amount_cents' => $amountCents,
                        'name' => $schedule->name,
                    ];
                }
            }
            usort($occurrences, fn ($a, $b) => strcmp($a['date'], $b['date']));

            if ($occurrences !== []) {
                $firstDate = $occurrences[0]['date'];
                $nextPayday = Carbon::parse($firstDate)->startOfDay();
                foreach ($occurrences as $occurrence) {
                    if ($occurrence['date'] === $firstDate) {
                        $expectedIncomeCents += $occurrence['amount_cents'];
                    }
                }
                foreach ($occurrences as $occurrence) {
                    $nextPaydays[] = [
                        'date' => $occurrence['date'],
                        'days_until' => (int) $asOf->diffInDays(Carbon::parse($occurrence['date']), false),
                        'name' => $occurrence['name'],
                        'amount' => Money::fromCents($occurrence['amount_cents']),
                        'frequency' => $occurrence['schedule']->frequency,
                    ];
                    if (count($nextPaydays) >= 5) {
                        break;
                    }
                }
            } else {
                $warnings[] = 'No upcoming payday date could be calculated from your active schedules. Check the schedule dates.';
            }
        } else {
            // Fall back to active recurring income items when no payday schedule exists.
            $recurringIncome = RecurringTransaction::where('user_id', $userId)
                ->where('type', 'income')
                ->where('is_active', true)
                ->orderBy('next_due_date')
                ->get();
            if ($recurringIncome->isNotEmpty()) {
                $source = 'recurring_income';
                /** @var array<int, array{date:string,source:RecurringTransaction,amount_cents:int}> $candidates */
                $candidates = [];
                foreach ($recurringIncome as $item) {
                    $currencyCode = $accountCurrencyMap[$item->account_id] ?? $base;
                    $amountCents = $convert($item->amount, $currencyCode);
                    if ($amountCents === null) {
                        continue;
                    }
                    $dates = RecurringSchedule::occurrencesBetween($item, $asOf, $asOf->copy()->addYear());
                    foreach (array_slice($dates, 0, 8) as $date) {
                        $candidates[] = [
                            'date' => $date->toDateString(),
                            'source' => $item,
                            'amount_cents' => $amountCents,
                        ];
                    }
                }
                usort($candidates, fn ($a, $b) => strcmp($a['date'], $b['date']));
                if ($candidates !== []) {
                    $firstDate = $candidates[0]['date'];
                    $nextPayday = Carbon::parse($firstDate)->startOfDay();
                    foreach ($candidates as $candidate) {
                        if ($candidate['date'] === $firstDate) {
                            $expectedIncomeCents += $candidate['amount_cents'];
                        }
                    }
                    foreach ($candidates as $candidate) {
                        $nextPaydays[] = [
                            'date' => $candidate['date'],
                            'days_until' => (int) $asOf->diffInDays(Carbon::parse($candidate['date']), false),
                            'name' => $candidate['source']->name,
                            'amount' => Money::fromCents($candidate['amount_cents']),
                            'frequency' => $candidate['source']->frequency,
                        ];
                        if (count($nextPaydays) >= 5) {
                            break;
                        }
                    }
                }
            }
        }

        if ($nextPayday === null) {
            return [
                'as_of' => $asOf->toDateString(),
                'currency' => $base,
                'symbol' => $symbol,
                'has_schedule' => false,
                'source' => $source,
                'next_payday' => null,
                'days_until' => null,
                'expected_income' => Money::fromCents(0),
                'available_balance' => Money::fromCents($availableCents),
                'obligations_before_payday' => [],
                'obligations_total' => Money::fromCents(0),
                'required_savings_before_payday' => Money::fromCents(0),
                'required_savings_monthly' => Money::fromCents(0),
                'savings_goals' => [],
                'buffer' => Money::fromCents(Money::toCents($user->minimum_cash_buffer ?? 0)),
                'safe_to_spend_total' => null,
                'safe_to_spend_per_day' => null,
                'projected_balance_after_payday' => null,
                'spendable_after_obligations' => Money::fromCents($availableCents),
                'risk' => 'unknown',
                'has_sufficient_data' => false,
                'next_paydays' => [],
                'warnings' => array_values(array_unique([
                    'Set your payday schedule to calculate how much is safe to spend before your next payday.',
                    ...$warnings,
                ])),
                'assumptions' => [
                    'No payday schedule is configured yet, so a fixed payday is not assumed.',
                    'Available balance uses recorded transactions and converted wallet balances in '.$base.'.',
                ],
            ];
        }

        $daysUntil = (int) $asOf->diffInDays($nextPayday, false);
        $daysUntil = max(0, $daysUntil);

        // Recurring bills that fall before or on the next payday.
        $obligations = [];
        $obligationsTotalCents = 0;
        $recurringBills = RecurringTransaction::where('user_id', $userId)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->orderBy('next_due_date')
            ->get();
        foreach ($recurringBills as $bill) {
            $currencyCode = $accountCurrencyMap[$bill->account_id] ?? $base;
            $amountCents = $convert($bill->amount, $currencyCode);
            if ($amountCents === null) {
                continue;
            }
            $occurrences = RecurringSchedule::occurrencesBetween($bill, $asOf, $nextPayday);
            foreach ($occurrences as $date) {
                $obligations[] = [
                    'name' => $bill->name,
                    'amount' => Money::fromCents($amountCents),
                    'date' => $date->toDateString(),
                    'days_until' => (int) $asOf->diffInDays($date, false),
                ];
                $obligationsTotalCents += $amountCents;
            }
        }
        usort($obligations, fn ($a, $b) => strcmp($a['date'], $b['date']));

        // Required savings contributions from goals with deadlines.
        $savingsGoals = [];
        $requiredSavingsMonthlyCents = 0;
        $requiredSavingsBeforePaydayCents = 0;
        $reserveDays = max(1, $daysUntil);
        foreach ($snapshot['goals'] as $goal) {
            if ($goal['required_monthly'] === null) {
                continue;
            }
            $monthlyCents = Money::toCents($goal['required_monthly']);
            if ($monthlyCents <= 0) {
                continue;
            }
            $reserveCents = (int) round($monthlyCents * min(1, $reserveDays / 30));
            $requiredSavingsMonthlyCents += $monthlyCents;
            $requiredSavingsBeforePaydayCents += $reserveCents;
            $savingsGoals[] = [
                'id' => $goal['id'],
                'name' => $goal['name'],
                'required_monthly' => Money::fromCents($monthlyCents),
                'reserve_before_payday' => Money::fromCents($reserveCents),
                'deadline' => $goal['deadline'],
            ];
        }

        $bufferCents = Money::toCents($user->minimum_cash_buffer ?? 0);
        $afterObligationsCents = $availableCents - $obligationsTotalCents;
        $spendableCents = $afterObligationsCents - $requiredSavingsBeforePaydayCents - $bufferCents;
        $safeToSpendTotalCents = max(0, $spendableCents);
        $daysForDaily = max(1, $daysUntil);
        $safeToSpendPerDayCents = intdiv($safeToSpendTotalCents, $daysForDaily);
        $projectedAfterPaydayCents = $afterObligationsCents - $requiredSavingsBeforePaydayCents + $expectedIncomeCents;

        if ($afterObligationsCents < 0) {
            $risk = 'high';
            $warnings[] = 'Your upcoming bills before payday exceed your available balance by '.Money::format(Money::fromCents(abs($afterObligationsCents)), $symbol).'.';
        } elseif ($spendableCents < 0) {
            $risk = 'medium';
            $warnings[] = 'After bills and savings reservations, you would need to use your '.Money::format(Money::fromCents($bufferCents), $symbol).' cash buffer.';
        } else {
            $risk = 'low';
        }

        if ($projectedAfterPaydayCents < 0) {
            $warnings[] = 'Your projected balance after payday is below zero.';
        }
        if ($missingCurrencies !== []) {
            $warnings[] = 'Some items in '.implode(', ', array_keys($missingCurrencies)).' were excluded because no exchange rate to '.$base.' is set.';
        }
        $primarySchedule = $schedules->first();
        if ($primarySchedule && $primarySchedule->frequency === 'irregular') {
            $warnings[] = 'Your payday schedule is irregular. The next payday is an estimate based on the date you entered.';
        }

        $assumptions = [
            'Available balance is your converted wallet total of '.Money::format(Money::fromCents($availableCents), $symbol).' as of '.$asOf->format('M j, Y').'.',
            'Includes active recurring bills due on or before your next payday of '.$nextPayday->format('M j, Y').'.',
            'Reserves required savings contributions for goals with deadlines (prorated for the '.$reserveDays.' day(s) until payday).',
            'Keeps your preferred minimum cash buffer of '.Money::format(Money::fromCents($bufferCents), $symbol).'.',
            'Safe-to-spend is an allowance estimate, not a guarantee. One-time or unrecorded expenses are not included.',
        ];

        return [
            'as_of' => $asOf->toDateString(),
            'currency' => $base,
            'symbol' => $symbol,
            'has_schedule' => true,
            'source' => $source,
            'next_payday' => $nextPayday->toDateString(),
            'days_until' => $daysUntil,
            'expected_income' => Money::fromCents($expectedIncomeCents),
            'available_balance' => Money::fromCents($availableCents),
            'obligations_before_payday' => $obligations,
            'obligations_total' => Money::fromCents($obligationsTotalCents),
            'required_savings_before_payday' => Money::fromCents($requiredSavingsBeforePaydayCents),
            'required_savings_monthly' => Money::fromCents($requiredSavingsMonthlyCents),
            'savings_goals' => $savingsGoals,
            'buffer' => Money::fromCents($bufferCents),
            'safe_to_spend_total' => Money::fromCents($safeToSpendTotalCents),
            'safe_to_spend_per_day' => Money::fromCents($safeToSpendPerDayCents),
            'projected_balance_after_payday' => Money::fromCents($projectedAfterPaydayCents),
            'spendable_after_obligations' => Money::fromCents($afterObligationsCents),
            'risk' => $risk,
            'has_sufficient_data' => true,
            'next_paydays' => $nextPaydays,
            'warnings' => array_values(array_unique($warnings)),
            'assumptions' => $assumptions,
        ];
    }
}
