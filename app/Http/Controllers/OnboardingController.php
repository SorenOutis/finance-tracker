<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompleteOnboardingRequest;
use App\Models\Account;
use App\Models\Budget;
use App\Models\RecurringTransaction;
use Database\Seeders\CategorySeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function show(): Response|RedirectResponse
    {
        if (request()->user()->is_onboarded) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/Onboarding', [
            'currencies' => [
                ['value' => 'PHP', 'label' => 'Philippine Peso', 'symbol' => '₱'],
                ['value' => 'USD', 'label' => 'US Dollar', 'symbol' => '$'],
                ['value' => 'EUR', 'label' => 'Euro', 'symbol' => '€'],
                ['value' => 'JPY', 'label' => 'Japanese Yen', 'symbol' => '¥'],
                ['value' => 'GBP', 'label' => 'British Pound', 'symbol' => '£'],
            ],
        ]);
    }

    public function store(CompleteOnboardingRequest $request): RedirectResponse
    {
        $onboardedNow = false;

        DB::transaction(function () use ($request, &$onboardedNow): void {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);

            if ($user->is_onboarded) {
                return;
            }

            $account = Account::create([
                'user_id' => $user->id,
                'name' => $request->validated('account_name'),
                'type' => $request->validated('account_type') ?? 'cash',
                'initial_balance' => $request->validated('initial_balance'),
                'currency' => $request->validated('currency'),
            ]);

            CategorySeeder::runForUser($user->id);

            $monthlyIncome = $request->validated('monthly_income');

            if ($monthlyIncome !== null && (float) $monthlyIncome > 0) {
                RecurringTransaction::create([
                    'user_id' => $user->id,
                    'account_id' => $account->id,
                    'name' => 'Monthly Income',
                    'amount' => $monthlyIncome,
                    'type' => 'income',
                    'category' => 'Salary',
                    'frequency' => 'monthly',
                    'next_due_date' => now()->toDateString(),
                    'is_active' => true,
                    'color' => '#3c4d3d',
                ]);
            }

            $monthlyBudget = $request->validated('monthly_budget');

            if ($monthlyBudget !== null && (float) $monthlyBudget > 0) {
                Budget::updateOrCreate(
                    ['user_id' => $user->id],
                    ['monthly_limit' => $monthlyBudget],
                );
            }

            $user->update([
                'is_onboarded' => true,
                'base_currency' => strtoupper((string) $request->validated('currency')),
            ]);

            $onboardedNow = true;
        });

        return redirect()
            ->route('dashboard')
            ->with('onboarding_completed', $onboardedNow);
    }

    public function complete(Request $request): RedirectResponse
    {
        $request->user()->update(['is_onboarded' => true]);

        return redirect()->route('dashboard');
    }
}
