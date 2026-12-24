<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Finance\ForecastService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecurringMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create([
            'base_currency' => 'PHP',
            'minimum_cash_buffer' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $currency = 'PHP', float $initial = 1000, string $name = 'Cash'): Account
    {
        return Account::create([
            'user_id' => $this->user->id,
            'name' => $name,
            'type' => 'cash',
            'initial_balance' => $initial,
            'currency' => $currency,
        ]);
    }

    private function recurring(
        string $name,
        float $amount,
        ?string $category = null,
        string $due = '2026-12-25',
        ?int $accountId = null,
    ): RecurringTransaction {
        return RecurringTransaction::create([
            'user_id' => $this->user->id,
            'account_id' => $accountId,
            'name' => $name,
            'amount' => $amount,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => $due,
            'is_active' => true,
            'category' => $category,
        ]);
    }

    private function expense(
        float $amount,
        string $date,
        ?string $category = null,
        ?string $description = null,
        ?int $accountId = null,
        ?string $currency = 'PHP',
        ?int $recurringId = null,
    ): Expense {
        return Expense::create([
            'user_id' => $this->user->id,
            'account_id' => $accountId,
            'recurring_transaction_id' => $recurringId,
            'amount' => $amount,
            'currency' => $currency,
            'date' => $date,
            'category' => $category,
            'description' => $description,
        ]);
    }

    private function forecast(): array
    {
        return app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));
    }

    public function test_unrelated_expense_with_identical_amount_and_category_is_not_matched(): void
    {
        $this->account();
        $this->recurring('Internet', 300, 'Utilities');
        $this->expense(300, '2026-12-10', 'Utilities', 'Groceries');

        $forecast = $this->forecast();

        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(300.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(400.0, $forecast['projected_balance']);
    }

    public function test_multiple_recurring_bills_with_identical_amounts_match_by_name(): void
    {
        $this->account();
        $this->recurring('Internet', 300, 'Utilities');
        $this->recurring('Phone', 300, 'Utilities');
        $this->expense(300, '2026-12-10', 'Utilities', 'Auto: Phone');
        $this->expense(300, '2026-12-11', 'Utilities', 'Unrelated repair');

        $forecast = $this->forecast();

        // Only the Phone bill posting is offset; the repair stays variable.
        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(600.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
    }

    public function test_same_amount_with_different_categories_does_not_match(): void
    {
        $this->account();
        $this->recurring('Internet', 300, 'Utilities');
        $this->expense(300, '2026-12-10', 'Food', 'Internet bill');

        $forecast = $this->forecast();

        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
    }

    public function test_recorded_bill_matches_after_currency_conversion(): void
    {
        $this->account('PHP', 1000, 'Peso cash');
        $usd = $this->account('USD', 0, 'Dollar cash');
        ExchangeRate::create([
            'user_id' => $this->user->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
            'rate' => 58,
        ]);
        $this->recurring('USD subscription', 10, 'Subscriptions', accountId: $usd->id);
        $this->expense(580, '2026-12-10', 'Subscriptions', 'Auto: USD subscription');

        $forecast = $this->forecast();

        // 10 USD x 58 = 580 PHP matches the recorded PHP bill.
        $this->assertEquals(0.0, $forecast['daily_variable_spend']);
        $this->assertEquals(580.0, $forecast['fixed_expenses']);
        $this->assertEquals(0.0, $forecast['variable_expenses']);
    }

    public function test_duplicate_recurring_posting_is_matched_by_source_link_without_matching_unrelated_expense(): void
    {
        $this->account();
        $bill = $this->recurring('Internet', 300, 'Utilities', due: '2026-12-21');

        $this->artisan('finance:post-recurring')->assertSuccessful();

        $posted = Expense::where('recurring_transaction_id', $bill->id)->firstOrFail();
        $this->assertSame($bill->id, $posted->recurring_transaction_id);

        // Simulate a duplicate posting for the same recurring transaction.
        $this->expense(300, '2026-12-21', 'Utilities', 'Auto: Internet', recurringId: $bill->id);
        // Unrelated expense with the same amount/category but no source link.
        $this->expense(300, '2026-12-21', 'Utilities', 'Unrelated purchase');

        $forecast = $this->forecast();

        // 900 trailing - 600 linked postings = 300 variable / 30 = 10 per day.
        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(0.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(400.0, $forecast['projected_balance']);
    }

    public function test_legacy_unlinked_expense_matches_only_its_bill(): void
    {
        $this->account();
        $this->recurring('Rent', 500, 'Housing');
        $this->recurring('Internet', 300, 'Utilities');
        $this->expense(500, '2026-12-10', 'Housing', 'Auto: Rent');
        $this->expense(300, '2026-12-11', 'Utilities', 'Random dinner');

        $forecast = $this->forecast();

        // Only the Rent posting is offset; 300 remains variable / 30 = 10 per day.
        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(800.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(-100.0, $forecast['projected_balance']);
    }

    public function test_posting_recurring_transactions_stores_the_source_identifier(): void
    {
        $account = $this->account();
        $expenseBill = $this->recurring('Internet', 300, 'Utilities', due: '2026-12-21');
        $incomeBill = RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 5000,
            'type' => 'income',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-21',
            'is_active' => true,
        ]);

        $this->artisan('finance:post-recurring')->assertSuccessful();

        $this->assertDatabaseHas('expenses', [
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'recurring_transaction_id' => $expenseBill->id,
        ]);
        $this->assertDatabaseHas('incomes', [
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'recurring_transaction_id' => $incomeBill->id,
        ]);
    }
}
