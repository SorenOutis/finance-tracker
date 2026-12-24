<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\Finance\CurrencyService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\LocalClock;
use Inertia\Inertia;

class WalletsController extends Controller
{
    public function __construct(
        private readonly FinancialSnapshotService $snapshots,
        private readonly CurrencyService $currency,
    ) {}

    public function __invoke()
    {
        $user = auth()->user();
        $now = LocalClock::now();
        $snapshot = $this->snapshots->build($user, $now);
        $startOfMonth = $now->copy()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();
        $base = $snapshot['currency'];

        $snapshotAccounts = collect($snapshot['balance']['accounts'])->keyBy('id');

        $accountCurrencyMap = Account::where('user_id', $user->id)
            ->pluck('currency', 'id')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->all();

        $monthIncomeGroups = \App\Models\Income::where('user_id', $user->id)
            ->whereNotNull('account_id')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->selectRaw('account_id, currency, SUM(amount) as total')
            ->groupBy('account_id', 'currency')
            ->get();
        $monthExpenseGroups = \App\Models\Expense::where('user_id', $user->id)
            ->whereNotNull('account_id')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->selectRaw('account_id, currency, SUM(amount) as total')
            ->groupBy('account_id', 'currency')
            ->get();
        $monthIn = [];
        $monthOut = [];
        foreach ($monthIncomeGroups as $group) {
            $accountCurrency = $accountCurrencyMap[$group->account_id] ?? $base;
            $txCurrency = strtoupper((string) ($group->currency ?: $accountCurrency));
            $converted = $this->currency->convertCents($user, \App\Services\Finance\Money::toCents($group->total), $txCurrency, $accountCurrency);
            if ($converted !== null) {
                $monthIn[$group->account_id] = ($monthIn[$group->account_id] ?? 0) + $converted;
            }
        }
        foreach ($monthExpenseGroups as $group) {
            $accountCurrency = $accountCurrencyMap[$group->account_id] ?? $base;
            $txCurrency = strtoupper((string) ($group->currency ?: $accountCurrency));
            $converted = $this->currency->convertCents($user, \App\Services\Finance\Money::toCents($group->total), $txCurrency, $accountCurrency);
            if ($converted !== null) {
                $monthOut[$group->account_id] = ($monthOut[$group->account_id] ?? 0) + $converted;
            }
        }

        $accounts = Account::where('user_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($account) use ($snapshotAccounts, $monthIn, $monthOut, $base) {
                $row = $snapshotAccounts[$account->id] ?? null;

                return [
                    'id' => $account->id,
                    'name' => $account->name,
                    'type' => $account->type,
                    'color' => $account->color,
                    'initial_balance' => (float) $account->initial_balance,
                    'credit_limit' => $account->credit_limit ? (float) $account->credit_limit : null,
                    'currency' => $row['currency'] ?? strtoupper($account->currency ?: $base),
                    'last4' => $account->last4,
                    'holder_name' => $account->holder_name,
                    'balance' => $row['balance'] ?? \App\Services\Finance\Money::fromCents(\App\Services\Finance\Money::toCents($account->initial_balance)),
                    'balance_base' => $row['balance_base'] ?? null,
                    'converted' => $row['converted'] ?? true,
                    'month_income' => \App\Services\Finance\Money::fromCents($monthIn[$account->id] ?? 0),
                    'month_expense' => \App\Services\Finance\Money::fromCents($monthOut[$account->id] ?? 0),
                ];
            });

        return Inertia::render('Wallets', [
            'accounts' => $accounts->values(),
            'totalBalance' => $snapshot['balance']['total'],
            'baseCurrency' => $base,
            'hasUnconverted' => $snapshot['balance']['has_unconverted'],
            'unconvertedAccounts' => $snapshot['balance']['unconverted_accounts'],
            'missingRates' => $snapshot['balance']['missing_rates'],
        ]);
    }
}
