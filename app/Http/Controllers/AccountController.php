<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function store(Request $request)
    {
        $currencyService = app(\App\Services\Finance\CurrencyService::class);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:gcash,maya,paypal,bank,cash,credit_card,crypto,other',
            'color' => 'nullable|string|max:32',
            'initial_balance' => 'nullable|numeric',
            'credit_limit' => 'nullable|numeric',
            'currency' => ['nullable', 'string', 'max:8', 'in:'.implode(',', $currencyService->codes())],
            'last4' => 'nullable|string|max:8',
            'holder_name' => 'nullable|string|max:255',
        ]);

        $validated['currency'] = strtoupper($validated['currency'] ?? $currencyService->baseCurrency($request->user()));

        Account::create([
            'user_id' => auth()->id(),
            ...$validated,
        ]);

        return redirect()->back();
    }

    public function update(Request $request, Account $account)
    {
        if ($account->user_id !== auth()->id()) {
            abort(403);
        }

        $currencyService = app(\App\Services\Finance\CurrencyService::class);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:gcash,maya,paypal,bank,cash,credit_card,crypto,other',
            'color' => 'nullable|string|max:32',
            'initial_balance' => 'nullable|numeric',
            'credit_limit' => 'nullable|numeric',
            'currency' => ['nullable', 'string', 'max:8', 'in:'.implode(',', $currencyService->codes())],
            'last4' => 'nullable|string|max:8',
            'holder_name' => 'nullable|string|max:255',
            'is_archived' => 'nullable|boolean',
        ]);
        if (! empty($validated['currency'])) {
            $validated['currency'] = strtoupper($validated['currency']);
        }

        $account->update($validated);

        return redirect()->back();
    }

    public function destroy(Account $account)
    {
        if ($account->user_id !== auth()->id()) {
            abort(403);
        }

        $account->delete();

        return redirect()->back();
    }
}
