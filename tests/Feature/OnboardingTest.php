<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_user_can_complete_onboarding_once(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $response = $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'Main Wallet',
            'initial_balance' => 1000,
            'currency' => 'PHP',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertTrue($user->refresh()->is_onboarded);
        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->id,
            'name' => 'Main Wallet',
            'type' => 'cash',
            'initial_balance' => 1000,
            'currency' => 'PHP',
        ]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'Duplicate',
            'initial_balance' => 0,
            'currency' => 'USD',
        ]);

        $this->assertDatabaseCount('accounts', 1);
    }

    public function test_unverified_user_cannot_access_onboarding(): void
    {
        $user = User::factory()->unverified()->create(['is_onboarded' => false]);

        $this->actingAs($user)->get(route('onboarding.show'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_onboarding_uses_selected_wallet_type_and_seeds_default_categories(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'GCash Wallet',
            'account_type' => 'gcash',
            'initial_balance' => 2500.5,
            'currency' => 'PHP',
        ])->assertRedirect(route('dashboard'));

        $account = Account::where('user_id', $user->id)->firstOrFail();

        $this->assertSame('GCash Wallet', $account->name);
        $this->assertSame('gcash', $account->type);
        $this->assertSame('PHP', $account->currency);
        $this->assertSame(16, Category::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'name' => 'Groceries',
            'type' => 'expense',
        ]);
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'name' => 'Salary',
            'type' => 'income',
        ]);
    }

    public function test_onboarding_creates_optional_monthly_income_and_budget(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'Main Wallet',
            'account_type' => 'bank',
            'initial_balance' => 10000,
            'currency' => 'PHP',
            'monthly_income' => 45000,
            'monthly_budget' => 20000,
        ])->assertRedirect(route('dashboard'));

        $account = Account::where('user_id', $user->id)->firstOrFail();

        $this->assertDatabaseHas('recurring_transactions', [
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Monthly Income',
            'amount' => 45000,
            'type' => 'income',
            'frequency' => 'monthly',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('budgets', [
            'user_id' => $user->id,
            'monthly_limit' => 20000,
        ]);
    }

    public function test_onboarding_skips_optional_income_and_budget_when_empty(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'Main Wallet',
            'initial_balance' => 0,
            'currency' => 'PHP',
            'monthly_income' => '',
            'monthly_budget' => '',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(0, RecurringTransaction::where('user_id', $user->id)->count());
        $this->assertSame(0, Budget::where('user_id', $user->id)->count());
    }

    public function test_onboarding_does_not_create_zero_optional_income_or_budget(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_name' => 'Main Wallet',
            'initial_balance' => 0,
            'currency' => 'PHP',
            'monthly_income' => 0,
            'monthly_budget' => 0,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(0, RecurringTransaction::where('user_id', $user->id)->count());
        $this->assertSame(0, Budget::where('user_id', $user->id)->count());
    }

    public function test_onboarding_validates_account_type_and_optional_amounts(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)
            ->from(route('onboarding.show'))
            ->post(route('onboarding.store'), [
                'account_name' => 'Main Wallet',
                'account_type' => 'gold',
                'initial_balance' => 100,
                'currency' => 'PHP',
                'monthly_income' => -5,
                'monthly_budget' => 'not-a-number',
            ])
            ->assertRedirect(route('onboarding.show'))
            ->assertSessionHasErrors(['account_type', 'monthly_income', 'monthly_budget']);

        $this->assertFalse($user->refresh()->is_onboarded);
        $this->assertDatabaseCount('accounts', 0);
    }

    public function test_onboarding_flashes_completion_flag_for_dashboard_tour(): void
    {
        $user = User::factory()->create(['is_onboarded' => false]);

        $this->actingAs($user)
            ->post(route('onboarding.store'), [
                'account_name' => 'Main Wallet',
                'initial_balance' => 0,
                'currency' => 'PHP',
            ])
            ->assertSessionHas('onboarding_completed', true);

        $user->refresh();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('flash.onboarding_completed', true));
    }

    public function test_flash_flag_is_false_on_regular_dashboard_visits(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('flash.onboarding_completed', false));
    }
}
