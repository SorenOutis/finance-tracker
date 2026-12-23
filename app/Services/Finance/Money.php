<?php

namespace App\Services\Finance;

/**
 * Decimal-safe money helpers. All calculations use integer minor units (centavos).
 */
final class Money
{
    /**
     * @var array<string, string>
     */
    private const SYMBOLS = [
        'PHP' => '₱',
        'USD' => '$',
        'EUR' => '€',
        'JPY' => '¥',
        'GBP' => '£',
        'AUD' => 'A$',
        'CAD' => 'C$',
        'SGD' => 'S$',
        'HKD' => 'HK$',
        'NZD' => 'NZ$',
        'CNY' => '¥',
        'KRW' => '₩',
        'INR' => '₹',
        'MYR' => 'RM',
        'THB' => '฿',
        'IDR' => 'Rp',
        'VND' => '₫',
        'AED' => 'د.إ',
        'SAR' => '﷼',
        'CHF' => 'CHF ',
    ];

    /**
     * Currencies that do not use minor units in normal display.
     *
     * @var list<string>
     */
    private const ZERO_DECIMAL = ['JPY', 'KRW', 'VND'];

    public static function toCents(float|int|string|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if (is_int($amount)) {
            return $amount * 100;
        }

        $raw = is_string($amount)
            ? trim($amount)
            : rtrim(rtrim(sprintf('%.8F', $amount), '0'), '.');
        $raw = str_replace([',', ' '], '', $raw);

        if (! preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            return (int) round(((float) $amount) * 100);
        }

        $sign = ($matches[1] ?? '') === '-' ? -1 : 1;
        $whole = (int) $matches[2];
        $fraction = str_pad($matches[3] ?? '', 3, '0');
        $cents = (int) substr($fraction, 0, 2);
        $thirdDigit = (int) $fraction[2];

        if ($thirdDigit >= 5) {
            $cents++;
        }

        return $sign * (($whole * 100) + $cents);
    }

    public static function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }

    public static function symbol(?string $currency = 'PHP'): string
    {
        $code = strtoupper(trim((string) ($currency ?: 'PHP')));

        return self::SYMBOLS[$code] ?? $code.' ';
    }

    public static function decimals(?string $currency = 'PHP'): int
    {
        return in_array(strtoupper(trim((string) ($currency ?: 'PHP'))), self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    public static function format(float|int|string|null $amount, ?string $symbol = null): string
    {
        $value = is_string($amount) ? (float) str_replace(',', '', $amount) : (float) ($amount ?? 0);
        $symbol ??= '₱';

        return $symbol.number_format($value, 2);
    }

    public static function formatIn(float|int|string|null $amount, string $currency = 'PHP'): string
    {
        $value = is_string($amount) ? (float) str_replace(',', '', $amount) : (float) ($amount ?? 0);

        return self::symbol($currency).number_format($value, self::decimals($currency));
    }
}
