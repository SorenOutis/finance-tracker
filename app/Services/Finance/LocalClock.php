<?php

namespace App\Services\Finance;

use Carbon\Carbon;

/**
 * Resolves the user's local calendar date from the browser timezone sent with
 * the request, so payday dates match the user's own "today".
 */
final class LocalClock
{
    public static function timezone(): string
    {
        $timezone = config('app.user_timezone');
        if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        return (string) config('app.timezone', 'UTC');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    public static function today(): Carbon
    {
        return self::now()->startOfDay();
    }
}
