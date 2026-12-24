<?php

namespace App\Services\Finance;

use App\Models\PaydaySchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Generates payday dates from a user's configured schedule.
 */
final class PaydayCalendar
{
    /**
     * @return array<int, CarbonInterface>
     */
    public static function occurrencesBetween(PaydaySchedule $schedule, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        if ($to->lt($from)) {
            return [];
        }

        $frequency = $schedule->frequency ?: 'monthly';

        if ($frequency === 'irregular') {
            if (! $schedule->next_pay_date) {
                return [];
            }
            $date = Carbon::parse($schedule->next_pay_date)->startOfDay();

            return $date->betweenIncluded($from, $to) ? [$date] : [];
        }

        if (in_array($frequency, ['weekly', 'biweekly'], true)) {
            if (! $schedule->next_pay_date) {
                return [];
            }

            $step = $frequency === 'weekly' ? 7 : 14;
            $date = Carbon::parse($schedule->next_pay_date)->startOfDay();
            $guard = 0;
            while ($date->lt($from) && $guard < 1000) {
                $date->addDays($step);
                $guard++;
            }

            $occurrences = [];
            while ($date->lte($to) && count($occurrences) < 500) {
                $occurrences[] = $date->copy();
                $date->addDays($step);
            }

            return $occurrences;
        }

        $days = [];
        if ($frequency === 'semi_monthly') {
            $first = (int) ($schedule->day_of_month ?: 0);
            $second = (int) ($schedule->second_day_of_month ?: 0);
            if ($first < 1 || $first > 31) {
                $first = 15;
            }
            if ($second < 1 || $second > 31) {
                $second = 30;
            }
            $days = [$first, $second];
        } else {
            $day = (int) ($schedule->day_of_month ?: 0);
            if ($day < 1 || $day > 31) {
                $day = $schedule->next_pay_date ? Carbon::parse($schedule->next_pay_date)->day : 1;
            }
            $days = [$day];
        }

        $occurrences = [];
        $cursor = $from->copy()->startOfMonth();
        $endMonth = $to->copy()->startOfMonth();
        $guard = 0;
        while ($cursor->lte($endMonth) && $guard < 400) {
            $daysInMonth = $cursor->daysInMonth;
            foreach ($days as $day) {
                $date = $cursor->copy()->day(min(max(1, $day), $daysInMonth));
                if ($date->gte($from) && $date->lte($to)) {
                    $occurrences[$date->toDateString()] = $date->copy();
                }
            }
            $cursor = $cursor->copy()->addMonthNoOverflow()->startOfMonth();
            $guard++;
        }

        ksort($occurrences);

        return array_values($occurrences);
    }

    public static function nextDate(PaydaySchedule $schedule, CarbonInterface $from): ?CarbonInterface
    {
        $occurrences = self::occurrencesBetween($schedule, $from, $from->copy()->addYear());

        return $occurrences[0] ?? null;
    }

    public static function monthlyEquivalentCents(PaydaySchedule $schedule): int
    {
        $cents = Money::toCents($schedule->amount);

        return match ($schedule->frequency) {
            'weekly' => (int) round($cents * 52 / 12),
            'biweekly' => (int) round($cents * 26 / 12),
            'semi_monthly' => $cents * 2,
            'irregular' => 0,
            default => $cents,
        };
    }
}
