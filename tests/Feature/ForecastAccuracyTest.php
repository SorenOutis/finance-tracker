<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PaydaySchedule;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Finance\ForecastService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForecastAccuracyTest extends TestCase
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
        string $type = 'expense',
        string $frequency = 'monthly',
        string $due = '2026-12-25',
        ?string $category = null,
        ?int $accountId = null,
    ): RecurringTransaction {
        return RecurringTransaction::create([
            'user_id' => $this->user->id,
            'account_id' => $accountId,
            'name' => $name,
            'amount' => $amount,
            'type' => $type,
            'frequency' => $frequency,
            'next_due_date' => $due,
            'is_active' => true,
            'category' => $category,
        ]);
    }

    private function expense(float $amount, string $date, ?string $category = null, ?string $description = null, ?int $accountId = null): Expense
    {
        return Expense::create([
            'user_id' => $this->user->id,
            'account_id' => $accountId,
            'amount' => $amount,
            'date' => $date,
            'category' => $category,
            'description' => $description,
        ]);
    }

    private function forecast(int $days = 30): array
    {
        return app(ForecastService::class)->forecast($this->user, $days, Carbon::parse('2026-12-21'));
    }

    public function test_recorded_recurring_bills_are_not_double_counted_and_variable_spend_stays_separate(): void
    {
        $this->account();
        $this->recurring('Internet', 300, category: 'Utilities');
        $this->expense(300, '2026-12-10', 'Utilities', 'Internet bill');
        $this->expense(300, '2026-12-15', 'Food', 'Groceries');

        $forecast = $this->forecast();

        // Trailing 600 - recorded bill 300 = 300 variable / 30 = 10 per day.
        // The Dec 25 bill is added once as a fixed expense.
        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(300.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(600.0, $forecast['expected_expenses']);
        $this->assertEquals(400.0, $forecast['projected_balance']);
        $this->assertCount(1, $forecast['upcoming_obligations']);
        $this->assertStringContainsString('removing recorded bills', implode(' ', $forecast['assumptions']));
    }

    public function test_scheduled_recurring_bills_only_stay_in_fixed_expenses_without_reducing_variable_spend(): void
    {
        $this->account();
        $this->recurring('Internet', 300, category: 'Utilities');
        $this->expense(300, '2026-12-15', 'Food', 'Groceries');

        $forecast = $this->forecast();

        // The bill is not in recorded spending, so it must not shrink variable spend.
        $this->assertEquals(10.0, $forecast['daily_variable_spend']);
        $this->assertEquals(300.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(600.0, $forecast['expected_expenses']);
        $this->assertEquals(400.0, $forecast['projected_balance']);
    }

    public function test_weekly_and_monthly_recurring_bills_are_both_included(): void
    {
        $this->account();
        $this->recurring('Rent', 500, due: '2026-12-25');
        $this->recurring('Gym', 100, frequency: 'weekly', due: '2026-12-22');

        $forecast = $this->forecast();

        // Rent on Dec 25 (500) + Gym on Dec 22, 29, Jan 5, 12, 19 (5 x 100).
        $this->assertEquals(1000.0, $forecast['fixed_expenses']);
        $this->assertEquals(0.0, $forecast['variable_expenses']);
        $this->assertEquals(0.0, $forecast['projected_balance']);
        $this->assertSame('medium', $forecast['risk']);
    }

    public function test_multiple_income_schedules_follow_their_payday_calendars(): void
    {
        $this->account();
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Freelance',
            'amount' => 3000,
            'frequency' => 'semi_monthly',
            'day_of_month' => 15,
            'second_day_of_month' => 30,
            'next_pay_date' => '2026-12-15',
            'is_active' => true,
        ]);
        $this->recurring('Old salary', 999, type: 'income', due: '2026-12-22');

        $forecast = $this->forecast();

        // Salary Jan 10 (2000) + Freelance Dec 30 and Jan 15 (2 x 3000).
        $this->assertTrue($forecast['uses_payday_schedules']);
        $this->assertEquals(8000.0, $forecast['expected_income']);
    }

    public function test_paydays_on_different_weekdays_and_irregular_income_use_the_schedule_dates(): void
    {
        $this->account(initial: 2000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Weekly gig',
            'amount' => 500,
            'frequency' => 'weekly',
            'next_pay_date' => '2026-12-22',
            'is_active' => true,
        ]);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Biweekly retainer',
            'amount' => 1000,
            'frequency' => 'biweekly',
            'next_pay_date' => '2026-12-28',
            'is_active' => true,
        ]);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Irregular bonus',
            'amount' => 1500,
            'frequency' => 'irregular',
            'next_pay_date' => '2027-01-05',
            'is_active' => true,
        ]);
        Income::create([
            'user_id' => $this->user->id,
            'amount' => 9000,
            'date' => '2026-12-18',
            'category' => 'One-off',
        ]);

        $forecast = $this->forecast();

        // Weekly: Dec 22, 29, Jan 5, 12, 19 = 2500.
        // Biweekly: Dec 28, Jan 11 = 2000. Irregular: Jan 5 = 1500.
        // The one-time recorded income is never projected forward.
        $this->assertEquals(6000.0, $forecast['expected_income']);
    }

    public function test_missing_history_and_zero_spending_are_reported_without_inventing_expenses(): void
    {
        $this->account(initial: 500);

        $forecast = $this->forecast();

        $this->assertFalse($forecast['has_sufficient_data']);
        $this->assertSame('low', $forecast['confidence']);
        $this->assertEquals(0.0, $forecast['variable_expenses']);
        $this->assertEquals(0.0, $forecast['fixed_expenses']);
        $this->assertEquals(500.0, $forecast['projected_balance']);

        $this->recurring('Internet', 200);
        $withBill = $this->forecast();

        $this->assertEquals(0.0, $withBill['variable_expenses']);
        $this->assertEquals(200.0, $withBill['fixed_expenses']);
        $this->assertEquals(300.0, $withBill['projected_balance']);
    }

    public function test_currency_conversion_applies_to_recurring_bills(): void
    {
        $this->account('PHP', 1000, 'Peso cash');
        $usd = $this->account('USD', 0, 'Dollar cash');
        ExchangeRate::create([
            'user_id' => $this->user->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
            'rate' => 58,
        ]);
        $this->recurring('USD subscription', 10, accountId: $usd->id);
        $this->expense(300, '2026-12-15', 'Food');

        $forecast = $this->forecast();

        // 10 USD x 58 = 580 PHP fixed; recorded PHP spending stays variable.
        $this->assertEquals(580.0, $forecast['fixed_expenses']);
        $this->assertEquals(300.0, $forecast['variable_expenses']);
        $this->assertEquals(120.0, $forecast['projected_balance']);
        $this->assertSame([], $forecast['missing_rates']);
    }

    public function test_negative_projected_balance_and_unconvertible_currency_are_flagged(): void
    {
        $this->account('PHP', 100, 'Peso cash');
        $usd = $this->account('USD', 0, 'Dollar cash');
        $this->recurring('Rent', 500, due: '2026-12-25');
        $this->recurring('USD bill', 10, due: '2026-12-26', accountId: $usd->id);

        $forecast = $this->forecast();

        $this->assertSame('high', $forecast['risk']);
        $this->assertContains('2026-12-25', $forecast['negative_balance_dates']);
        $this->assertEquals(500.0, $forecast['fixed_expenses']);
        $this->assertContains('USD', $forecast['missing_rates']);
        $this->assertStringContainsString('USD', implode(' ', $forecast['assumptions']));
    }

    public function test_duplicate_recurring_schedules_are_both_projected_but_a_recorded_bill_matches_once(): void
    {
        $this->account();
        $this->recurring('Internet', 300);
        $this->recurring('Internet duplicate', 300);
        $this->expense(300, '2026-12-10', 'Utilities', 'Internet');

        $forecast = $this->forecast();

        // The one recorded 300 bill offsets only one scheduled item, so variable
        // spending becomes 0 while both scheduled future bills are included.
        $this->assertEquals(0.0, $forecast['daily_variable_spend']);
        $this->assertEquals(600.0, $forecast['fixed_expenses']);
        $this->assertEquals(0.0, $forecast['variable_expenses']);
        $this->assertEquals(400.0, $forecast['projected_balance']);
    }
}
