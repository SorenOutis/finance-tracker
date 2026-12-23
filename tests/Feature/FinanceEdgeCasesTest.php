<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PaydaySchedule;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\PaydayCalendar;
use App\Services\Finance\RecurringSchedule;
use App\Services\Finance\SimulationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create(['base_currency' => 'PHP']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(User $user, float $initial = 0, string $currency = 'PHP'): Account
    {
        return Account::create([
            'user_id' => $user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'initial_balance' => $initial,
            'currency' => $currency,
        ]);
    }

    private function snapshot(?User $user = null): array
    {
        return app(FinancialSnapshotService::class)->build(
            $user ?? $this->user,
            Carbon::parse('2026-12-21'),
        );
    }

    // ─── Empty data ─────────────────────────────────────────────

    public function test_empty_accounts_produce_a_zeroed_snapshot_without_errors(): void
    {
        $snapshot = $this->snapshot();

        $this->assertEquals(0.0, $snapshot['balance']['total']);
        $this->assertSame([], $snapshot['balance']['accounts']);
        $this->assertEquals(0.0, $snapshot['month']['net']);
        $this->assertSame([], $snapshot['categories']['current']);
        $this->assertFalse($snapshot['data_quality']['has_missing_rates']);
        $this->assertNull($snapshot['budget']);
    }

    // ─── Missing exchange rates ─────────────────────────────────

    public function test_wallet_in_foreign_currency_is_excluded_when_no_rate_exists(): void
    {
        $this->account($this->user, 100, 'USD');

        $snapshot = $this->snapshot();

        $this->assertTrue($snapshot['balance']['has_unconverted']);
        $this->assertContains('USD', $snapshot['data_quality']['missing_rates']);
        $this->assertCount(1, $snapshot['balance']['unconverted_accounts']);
        $this->assertEquals(0.0, $snapshot['balance']['total']);
        $this->assertNotEmpty($snapshot['data_quality']['notes']);
    }

    public function test_expense_in_foreign_currency_without_rate_is_reported_not_guessed(): void
    {
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 50,
            'currency' => 'USD',
            'date' => '2026-12-10',
            'category' => 'Shopping',
        ]);

        $snapshot = $this->snapshot();

        $this->assertEquals(0.0, $snapshot['month']['actual_expense']);
        $this->assertContains('USD', $snapshot['data_quality']['missing_rates']);
    }

    // ─── Multiple currencies ────────────────────────────────────

    public function test_foreign_currency_wallet_converts_with_the_stored_rate(): void
    {
        ExchangeRate::create([
            'user_id' => $this->user->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
            'rate' => 56,
        ]);
        $this->account($this->user, 100, 'USD');
        $this->account($this->user, 500, 'PHP');

        $snapshot = $this->snapshot();

        // 100 USD * 56 + 500 PHP.
        $this->assertEquals(6100.0, $snapshot['balance']['total']);
        $this->assertFalse($snapshot['balance']['has_unconverted']);
    }

    // ─── Negative balances ─────────────────────────────────────

    public function test_negative_wallet_balance_flows_into_total_and_forecast(): void
    {
        $this->account($this->user, -500);

        $snapshot = $this->snapshot();
        $this->assertEquals(-500.0, $snapshot['balance']['total']);

        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));
        $this->assertLessThan(0, $forecast['lowest_balance']);
        $this->assertNotEmpty($forecast['negative_balance_dates']);
        $this->assertSame('high', $forecast['risk']);
    }

    // ─── Large values & decimal precision ──────────────────────

    public function test_large_transaction_amounts_keep_cent_precision(): void
    {
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 123456789.99,
            'date' => '2026-12-05',
            'category' => 'Big',
        ]);

        $snapshot = $this->snapshot();

        $this->assertSame(12345678999, \App\Services\Finance\Money::toCents($snapshot['month']['actual_expense']));
    }

    public function test_many_decimal_expenses_sum_exactly(): void
    {
        foreach (range(1, 10) as $i) {
            Expense::create([
                'user_id' => $this->user->id,
                'amount' => 0.10,
                'date' => sprintf('2026-12-%02d', $i),
                'category' => 'Cents',
            ]);
        }

        $snapshot = $this->snapshot();

        $this->assertSame(100, \App\Services\Finance\Money::toCents($snapshot['month']['actual_expense']));
    }

    // ─── Duplicate scheduled transactions ──────────────────────

    public function test_running_the_recurring_poster_twice_does_not_duplicate_records(): void
    {
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Rent',
            'amount' => 1000,
            'type' => 'expense',
            'category' => 'Rent',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-21',
            'is_active' => true,
        ]);

        $this->artisan('finance:post-recurring')->assertSuccessful();
        $this->artisan('finance:post-recurring')->assertSuccessful();

        $this->assertSame(1, Expense::where('user_id', $this->user->id)->count());
    }

    public function test_month_end_recurring_dates_do_not_overflow_into_the_next_month(): void
    {
        Carbon::setTestNow('2026-01-31 09:00:00');

        $tx = RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Rent',
            'amount' => 1000,
            'type' => 'expense',
            'category' => 'Rent',
            'frequency' => 'monthly',
            'next_due_date' => '2026-01-31',
            'is_active' => true,
        ]);

        $this->artisan('finance:post-recurring')->assertSuccessful();

        $this->assertSame(
            '2026-02-28',
            $tx->fresh()->next_due_date->toDateString(),
        );
        $this->assertSame(
            '2026-02-28',
            RecurringSchedule::advance(Carbon::parse('2026-01-31'), 'monthly')->toDateString(),
        );
    }

    // ─── Irregular paydays ─────────────────────────────────────

    public function test_payday_calendar_handles_irregular_biweekly_and_short_months(): void
    {
        $irregular = new PaydaySchedule([
            'frequency' => 'irregular',
            'next_pay_date' => '2026-12-24',
        ]);
        $this->assertCount(
            1,
            PaydayCalendar::occurrencesBetween($irregular, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')),
        );

        $biweekly = new PaydaySchedule([
            'frequency' => 'biweekly',
            'next_pay_date' => '2026-12-01',
        ]);
        $this->assertCount(
            3,
            PaydayCalendar::occurrencesBetween($biweekly, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')),
        );

        $semiMonthly = new PaydaySchedule([
            'frequency' => 'semi_monthly',
            'day_of_month' => 15,
            'second_day_of_month' => 31,
        ]);
        // February has no 31st - clamps to the 28th.
        $february = PaydayCalendar::occurrencesBetween($semiMonthly, Carbon::parse('2026-02-01'), Carbon::parse('2026-02-28'));
        $this->assertCount(2, $february);
        $this->assertSame('2026-02-28', $february[1]->toDateString());
    }

    // ─── Payday intelligence ───────────────────────────────────

    public function test_payday_intelligence_handles_multiple_payment_dates(): void
    {
        $this->account($this->user, 10000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 5000,
            'frequency' => 'semi_monthly',
            'next_pay_date' => '2026-12-15',
            'day_of_month' => 15,
            'second_day_of_month' => 30,
            'is_active' => true,
        ]);

        $payday = app(\App\Services\Finance\PaydayService::class)->build(
            $this->user,
            Carbon::parse('2026-12-21'),
        );

        $this->assertTrue($payday['has_schedule']);
        $this->assertSame('2026-12-30', $payday['next_payday']);
        $this->assertSame(9, $payday['days_until']);
        $this->assertEquals(5000.0, $payday['expected_income']);
    }

    public function test_payday_safe_to_spend_reserves_bills_due_before_payday(): void
    {
        $this->account($this->user, 1000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'next_pay_date' => '2026-12-31',
            'day_of_month' => 31,
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Internet',
            'amount' => 300,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $payday = app(\App\Services\Finance\PaydayService::class)->build(
            $this->user,
            Carbon::parse('2026-12-21'),
        );

        $this->assertEquals(300.0, $payday['obligations_total']);
        $this->assertEquals(700.0, $payday['spendable_after_obligations']);
        $this->assertEquals(700.0, $payday['safe_to_spend_total']);
    }

    // ─── Forecast with no history ──────────────────────────────

    public function test_forecast_reports_low_confidence_without_history(): void
    {
        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));

        $this->assertFalse($forecast['has_sufficient_data']);
        $this->assertSame('low', $forecast['confidence']);
        $this->assertEquals(0.0, $forecast['daily_variable_spend']);
        $this->assertCount(31, $forecast['series']);
    }

    // ─── Simulator ─────────────────────────────────────────────

    public function test_simulator_caps_category_cut_at_recorded_spending(): void
    {
        $this->account($this->user, 5000);
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 250,
            'date' => '2026-12-10',
            'category' => 'Dining',
        ]);

        $simulation = app(SimulationService::class)->simulate($this->user, [
            'months' => 6,
            'category_cut' => 1000,
            'category_cut_category' => 'Dining',
        ], Carbon::parse('2026-12-21'));

        $this->assertEquals(250.0, $simulation['summary']['category_cut']);
        $this->assertTrue(
            collect($simulation['assumptions'])->contains(fn (string $line) => str_contains($line, 'capped')),
        );
    }

    public function test_simulator_never_modifies_recorded_finances(): void
    {
        $this->account($this->user, 5000);
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 250,
            'date' => '2026-12-10',
            'category' => 'Dining',
        ]);
        $expensesBefore = Expense::count();
        $accountsBefore = Account::count();

        app(SimulationService::class)->simulate($this->user, [
            'months' => 12,
            'income_change_percent' => -100,
            'expense_change_percent' => 500,
            'one_time_purchase' => 100000,
            'extra_debt_payment' => 5000,
        ], Carbon::parse('2026-12-21'));

        $this->assertSame($expensesBefore, Expense::count());
        $this->assertSame($accountsBefore, Account::count());
    }

    // ─── User isolation ────────────────────────────────────────

    public function test_snapshots_only_include_the_owners_records(): void
    {
        $other = User::factory()->create(['base_currency' => 'PHP']);
        $this->account($this->user, 100);
        $this->account($other, 9999);

        Income::create([
            'user_id' => $this->user->id,
            'amount' => 50,
            'date' => '2026-12-02',
            'category' => 'Gift',
        ]);
        Income::create([
            'user_id' => $other->id,
            'amount' => 777777,
            'date' => '2026-12-02',
            'category' => 'Gift',
        ]);

        $mine = $this->snapshot($this->user);
        $theirs = $this->snapshot($other);

        $this->assertEquals(100.0, $mine['balance']['total']);
        $this->assertEquals(50.0, $mine['month']['actual_income']);
        $this->assertEquals(9999.0, $theirs['balance']['total']);
        $this->assertEquals(777777.0, $theirs['month']['actual_income']);
    }
}
