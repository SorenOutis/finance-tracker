<?php

namespace App\Services\Finance;

use App\Models\RecurringTransaction;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class RecurringSchedule
{
    public static function advance(CarbonInterface $date, string $frequency): CarbonInterface
    {
        $next = $date->copy();

        return match ($frequency) {
            'weekly' => $next->addWeek(),
            'yearly' => $next->addYearNoOverflow(),
            default => $next->addMonthNoOverflow(),
        };
    }

    /**
     * List all scheduled occurrences of a recurring transaction inside a date range.
     *
     * @return array<int, CarbonInterface>
     */
    public static function occurrencesBetween(RecurringTransaction $recurring, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $date = Carbon::parse($recurring->next_due_date)->startOfDay();

        $guard = 0;
        while ($date->lt($from) && $guard < 1000) {
            $date = self::advance($date, $recurring->frequency);
            $guard++;
        }

        $occurrences = [];
        while ($date->lte($to) && count($occurrences) < 500) {
            $occurrences[] = $date->copy();
            $date = self::advance($date, $recurring->frequency);
        }

        return $occurrences;
    }

    public static function monthlyEquivalentCents(RecurringTransaction $recurring): int
    {
        $cents = Money::toCents($recurring->amount);

        return match ($recurring->frequency) {
            'weekly' => (int) round($cents * 52 / 12),
            'yearly' => (int) round($cents / 12),
            default => $cents,
        };
    }
}
