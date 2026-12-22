<?php

namespace App\Services\Finance;

/**
 * Decimal-safe money helpers. All calculations use integer centavos.
 */
final class Money
{
    public static function toCents(float|int|string|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return (int) round(((float) $amount) * 100);
    }

    public static function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }

    public static function format(float|int|string|null $amount, string $symbol = '₱'): string
    {
        $value = is_string($amount) ? (float) $amount : (float) ($amount ?? 0);

        return $symbol.number_format($value, 2);
    }
}
