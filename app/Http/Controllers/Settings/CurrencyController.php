<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ExchangeRate;
use App\Services\Finance\CurrencyService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CurrencyController extends Controller
{
    public function __construct(private readonly CurrencyService $currency) {}

    public function edit(Request $request)
    {
        $user = $request->user();
        $base = $this->currency->baseCurrency($user);
        $rates = $this->currency->rates($user);

        $usedCurrencies = Account::where('user_id', $user->id)
            ->pluck('currency')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->unique()
            ->reject(fn ($code) => $code === $base)
            ->values()
            ->all();

        return Inertia::render('settings/Currency', [
            'baseCurrency' => $base,
            'minimumCashBuffer' => (float) ($user->minimum_cash_buffer ?? 0),
            'supported' => $this->currency->supported(),
            'usedCurrencies' => $usedCurrencies,
            'rates' => collect($usedCurrencies)->mapWithKeys(fn ($code) => [
                $code => [
                    'rate' => $rates[$code]['rate'] ?? null,
                    'fetched_at' => $rates[$code]['fetched_at'] ?? null,
                    'updated_at' => $rates[$code]['updated_at'] ?? null,
                ],
            ])->all(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $codes = $this->currency->codes();

        $validated = $request->validate([
            'base_currency' => ['required', 'string', 'in:'.implode(',', $codes)],
            'minimum_cash_buffer' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'rates' => ['nullable', 'array'],
            'rates.*' => ['nullable', 'numeric', 'min:0.00000001', 'max:999999999'],
        ]);

        $base = strtoupper($validated['base_currency']);
        $user->update([
            'base_currency' => $base,
            'minimum_cash_buffer' => $validated['minimum_cash_buffer'] ?? 0,
        ]);

        if ($request->has('rates')) {
            $submittedRates = $validated['rates'] ?? [];
            $existing = ExchangeRate::where('user_id', $user->id)
                ->where('base_currency', $base)
                ->get()
                ->keyBy(fn (ExchangeRate $row) => strtoupper($row->currency));

            foreach ($existing as $code => $row) {
                if ($code === $base || ! array_key_exists($code, $submittedRates) || $submittedRates[$code] === null || $submittedRates[$code] === '') {
                    $row->delete();
                }
            }

            foreach ($submittedRates as $code => $rate) {
                $code = strtoupper((string) $code);
                if ($code === $base || ! in_array($code, $codes, true) || $rate === null || $rate === '') {
                    continue;
                }
                ExchangeRate::updateOrCreate(
                    ['user_id' => $user->id, 'base_currency' => $base, 'currency' => $code],
                    ['rate' => $rate, 'fetched_at' => now()],
                );
            }
        }

        $this->currency->clearCache($user->id);

        return back();
    }
}
