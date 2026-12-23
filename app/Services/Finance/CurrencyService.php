<?php

namespace App\Services\Finance;

use App\Models\ExchangeRate;
use App\Models\User;

/**
 * Resolves a user's base currency, exchange rates, and safe conversions.
 * Rates are stored by the user and always describe 1 unit of a foreign
 * currency in units of the user's base currency.
 */
class CurrencyService
{
    /**
     * @var array<string, array{label:string,symbol:string,decimals:int}>
     */
    public const CURRENCIES = [
        'PHP' => ['label' => 'Philippine Peso', 'symbol' => '₱', 'decimals' => 2],
        'USD' => ['label' => 'US Dollar', 'symbol' => '$', 'decimals' => 2],
        'EUR' => ['label' => 'Euro', 'symbol' => '€', 'decimals' => 2],
        'JPY' => ['label' => 'Japanese Yen', 'symbol' => '¥', 'decimals' => 0],
        'GBP' => ['label' => 'British Pound', 'symbol' => '£', 'decimals' => 2],
        'AUD' => ['label' => 'Australian Dollar', 'symbol' => 'A$', 'decimals' => 2],
        'CAD' => ['label' => 'Canadian Dollar', 'symbol' => 'C$', 'decimals' => 2],
        'SGD' => ['label' => 'Singapore Dollar', 'symbol' => 'S$', 'decimals' => 2],
        'HKD' => ['label' => 'Hong Kong Dollar', 'symbol' => 'HK$', 'decimals' => 2],
        'NZD' => ['label' => 'New Zealand Dollar', 'symbol' => 'NZ$', 'decimals' => 2],
        'CNY' => ['label' => 'Chinese Yuan', 'symbol' => '¥', 'decimals' => 2],
        'KRW' => ['label' => 'South Korean Won', 'symbol' => '₩', 'decimals' => 0],
        'INR' => ['label' => 'Indian Rupee', 'symbol' => '₹', 'decimals' => 2],
        'MYR' => ['label' => 'Malaysian Ringgit', 'symbol' => 'RM', 'decimals' => 2],
        'THB' => ['label' => 'Thai Baht', 'symbol' => '฿', 'decimals' => 2],
        'IDR' => ['label' => 'Indonesian Rupiah', 'symbol' => 'Rp', 'decimals' => 2],
        'VND' => ['label' => 'Vietnamese Dong', 'symbol' => '₫', 'decimals' => 0],
        'AED' => ['label' => 'UAE Dirham', 'symbol' => 'د.إ', 'decimals' => 2],
        'SAR' => ['label' => 'Saudi Riyal', 'symbol' => '﷼', 'decimals' => 2],
        'CHF' => ['label' => 'Swiss Franc', 'symbol' => 'CHF ', 'decimals' => 2],
    ];

    /**
     * @var array<string, array<string, array{rate:float, fetched_at:?string, updated_at:?string}>>
     */
    private array $cache = [];

    /**
     * @return list<array{value:string,label:string,symbol:string,decimals:int}>
     */
    public function supported(): array
    {
        $result = [];
        foreach (self::CURRENCIES as $code => $meta) {
            $result[] = ['value' => $code, ...$meta];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys(self::CURRENCIES);
    }

    public function isSupported(?string $currency): bool
    {
        return isset(self::CURRENCIES[strtoupper(trim((string) $currency))]);
    }

    public function baseCurrency(?User $user): string
    {
        $code = strtoupper(trim((string) ($user?->base_currency ?: 'PHP')));

        return isset(self::CURRENCIES[$code]) ? $code : 'PHP';
    }

    /**
     * @return array{code:string,label:string,symbol:string,decimals:int}
     */
    public function meta(?string $currency): array
    {
        $code = strtoupper(trim((string) ($currency ?: 'PHP')));
        $meta = self::CURRENCIES[$code] ?? ['label' => $code, 'symbol' => Money::symbol($code), 'decimals' => Money::decimals($code)];

        return ['code' => $code, ...$meta];
    }

    public function symbol(?string $currency): string
    {
        return Money::symbol($currency);
    }

    /**
     * @return array<string, array{rate:float, fetched_at:?string, updated_at:?string}>
     */
    public function rates(User $user): array
    {
        $base = $this->baseCurrency($user);
        $key = $user->id.'|'.$base;

        if (! array_key_exists($key, $this->cache)) {
            $this->cache[$key] = ExchangeRate::where('user_id', $user->id)
                ->where('base_currency', $base)
                ->get()
                ->mapWithKeys(fn (ExchangeRate $row) => [
                    strtoupper($row->currency) => [
                        'rate' => (float) $row->rate,
                        'fetched_at' => $row->fetched_at?->toISOString(),
                        'updated_at' => $row->updated_at?->toISOString(),
                    ],
                ])
                ->all();
        }

        return $this->cache[$key];
    }

    public function clearCache(?int $userId = null): void
    {
        if ($userId === null) {
            $this->cache = [];

            return;
        }

        foreach (array_keys($this->cache) as $key) {
            if (str_starts_with($key, $userId.'|')) {
                unset($this->cache[$key]);
            }
        }
    }

    /**
     * Rate to convert 1 unit of $from into $to. Returns null when no rate exists.
     */
    public function rate(User $user, string $from, ?string $to = null): ?float
    {
        $base = $this->baseCurrency($user);
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to ?? $base));

        if ($from === '' || $to === '') {
            return null;
        }
        if ($from === $to) {
            return 1.0;
        }

        $rates = $this->rates($user);

        if ($to === $base) {
            $row = $rates[$from] ?? null;

            return ($row && $row['rate'] > 0) ? $row['rate'] : null;
        }

        if ($from === $base) {
            $row = $rates[$to] ?? null;

            return ($row && $row['rate'] > 0) ? 1 / $row['rate'] : null;
        }

        $fromRow = $rates[$from] ?? null;
        $toRow = $rates[$to] ?? null;
        if (! $fromRow || ! $toRow || $fromRow['rate'] <= 0 || $toRow['rate'] <= 0) {
            return null;
        }

        return $fromRow['rate'] / $toRow['rate'];
    }

    /**
     * Convert minor units from one currency to another. Returns null when no rate exists.
     */
    public function convertCents(User $user, int $cents, string $from, ?string $to = null): ?int
    {
        $base = $this->baseCurrency($user);
        $target = strtoupper(trim($to ?? $base));
        $source = strtoupper(trim($from));

        if ($source === '' || $source === $target) {
            return $cents;
        }

        $rate = $this->rate($user, $source, $target);
        if ($rate === null) {
            return null;
        }

        return (int) round($cents * $rate);
    }
}
