<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AiConversation;
use App\Models\AiSetting;
use App\Models\Budget;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PaydaySchedule;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\PaydayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseTwoToFiveTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 09:00:00');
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

    private function account(User $user, float $initial = 0, string $currency = 'PHP', string $name = 'Cash'): Account
    {
        return Account::create([
            'user_id' => $user->id,
            'name' => $name,
            'type' => 'cash',
            'initial_balance' => $initial,
            'currency' => $currency,
        ]);
    }

    // ─── Phase 2: Currency accuracy & data integrity ────────────

    public function test_foreign_currency_accounts_convert_with_the_users_rate(): void
    {
        $this->account($this->user, 1000, 'PHP', 'Peso cash');
        $usd = $this->account($this->user, 100, 'USD', 'Dollar cash');

        ExchangeRate::create([
            'user_id' => $this->user->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
            'rate' => 58,
        ]);

        Income::create([
            'user_id' => $this->user->id,
            'account_id' => $usd->id,
            'amount' => 100,
            'date' => '2026-12-20',
            'category' => 'Salary',
            'currency' => 'USD',
        ]);

        $snapshot = app(FinancialSnapshotService::class)->build($this->user, Carbon::parse('2026-12-22'));

        // 1000 PHP + (100 USD initial + 100 USD income) * 58 = 12,600 PHP.
        $this->assertEquals(12600.0, $snapshot['balance']['total']);
        $this->assertEquals(5800.0, $snapshot['month']['actual_income']);
        $this->assertFalse($snapshot['balance']['has_unconverted']);
        $this->assertSame([], $snapshot['data_quality']['missing_rates']);
    }

    public function test_missing_exchange_rate_excludes_amounts_and_warns_instead_of_guessing(): void
    {
        $this->account($this->user, 1000, 'PHP', 'Peso cash');
        $usd = $this->account($this->user, 100, 'USD', 'Dollar cash');

        Income::create([
            'user_id' => $this->user->id,
            'account_id' => $usd->id,
            'amount' => 100,
            'date' => '2026-12-20',
            'category' => 'Salary',
            'currency' => 'USD',
        ]);
        Expense::create([
            'user_id' => $this->user->id,
            'account_id' => $usd->id,
            'amount' => 40,
            'date' => '2026-12-21',
            'category' => 'Food',
            'currency' => 'USD',
        ]);

        $snapshot = app(FinancialSnapshotService::class)->build($this->user, Carbon::parse('2026-12-22'));

        $this->assertEquals(1000.0, $snapshot['balance']['total']);
        $this->assertEquals(0.0, $snapshot['month']['actual_income']);
        $this->assertEquals(0.0, $snapshot['month']['actual_expense']);
        $this->assertTrue($snapshot['balance']['has_unconverted']);
        $this->assertContains('USD', $snapshot['data_quality']['missing_rates']);
        $this->assertNotEmpty($snapshot['data_quality']['notes']);
        $this->assertStringContainsString('USD', $snapshot['data_quality']['notes'][0]);

        $dashboard = $this->actingAs($this->user)->get(route('dashboard'));
        $dashboard->assertOk();
        $props = $dashboard->original->getData()['page']['props'];
        $this->assertTrue($props['intelligence']['dataQuality']['has_missing_rates']);
        $this->assertContains('USD', $props['intelligence']['dataQuality']['missing_rates']);
    }

    public function test_snapshot_keeps_actual_and_projected_month_amounts_separate(): void
    {
        $account = $this->account($this->user, 1000);

        Income::create([
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'amount' => 100,
            'date' => '2026-12-20',
            'category' => 'Salary',
        ]);
        Expense::create([
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'amount' => 300,
            'date' => '2026-12-21',
            'category' => 'Food',
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Client retainer',
            'amount' => 500,
            'type' => 'income',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Internet',
            'amount' => 200,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-28',
            'is_active' => true,
        ]);
        Budget::create([
            'user_id' => $this->user->id,
            'monthly_limit' => 1000,
        ]);

        $snapshot = app(FinancialSnapshotService::class)->build($this->user, Carbon::parse('2026-12-22'));

        $this->assertEquals(100.0, $snapshot['month']['income']);
        $this->assertEquals(100.0, $snapshot['month']['actual_income']);
        $this->assertEquals(500.0, $snapshot['month']['scheduled_income_remaining']);
        $this->assertEquals(600.0, $snapshot['month']['projected_income']);

        $this->assertEquals(300.0, $snapshot['month']['actual_expense']);
        $this->assertEquals(200.0, $snapshot['month']['scheduled_expense_remaining']);
        $this->assertEquals(500.0, $snapshot['month']['projected_expense']);

        $this->assertEquals(-200.0, $snapshot['month']['net']);
        $this->assertEquals(100.0, $snapshot['month']['projected_net']);

        // Budget spent uses actual recorded expenses, not projections.
        $this->assertEquals(300.0, $snapshot['budget']['spent']);
        $this->assertEquals(700.0, $snapshot['budget']['remaining']);
    }

    public function test_currency_and_transactions_are_isolated_per_user(): void
    {
        $other = User::factory()->create(['base_currency' => 'PHP']);
        $this->account($other, 9999, 'PHP', 'Other cash');
        Income::create([
            'user_id' => $other->id,
            'amount' => 1234,
            'date' => '2026-12-20',
            'category' => 'Salary',
        ]);
        ExchangeRate::create([
            'user_id' => $other->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
            'rate' => 99,
        ]);

        $this->account($this->user, 100, 'PHP', 'My cash');
        $this->account($this->user, 10, 'USD', 'My dollars');

        $snapshot = app(FinancialSnapshotService::class)->build($this->user, Carbon::parse('2026-12-22'));

        $this->assertEquals(100.0, $snapshot['balance']['total']);
        $this->assertEquals(0.0, $snapshot['month']['actual_income']);
        $this->assertContains('USD', $snapshot['data_quality']['missing_rates']);

        $this->actingAs($this->user)
            ->patch('/settings/currency', ['base_currency' => 'PHP', 'minimum_cash_buffer' => 0])
            ->assertRedirect();

        $other->refresh();
        $this->assertSame('PHP', $other->base_currency);
    }

    public function test_currency_settings_update_rates_and_keep_them_when_saving_buffer_only(): void
    {
        $this->account($this->user, 100, 'USD', 'Dollars');

        $this->actingAs($this->user)
            ->patch('/settings/currency', [
                'base_currency' => 'PHP',
                'minimum_cash_buffer' => 500,
                'rates' => ['USD' => 58],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('exchange_rates', [
            'user_id' => $this->user->id,
            'base_currency' => 'PHP',
            'currency' => 'USD',
        ]);
        $this->assertEquals(500.0, (float) $this->user->fresh()->minimum_cash_buffer);

        // Saving the buffer from Payday page (no rates key) must not delete rates.
        $this->actingAs($this->user)
            ->patch('/settings/currency', [
                'base_currency' => 'PHP',
                'minimum_cash_buffer' => 750,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('exchange_rates', 1);
        $this->assertEquals(750.0, (float) $this->user->fresh()->minimum_cash_buffer);
    }

    // ─── Phase 3: Payday Intelligence ───────────────────────────

    public function test_payday_safe_to_spend_uses_balance_bills_buffer_and_days_until_payday(): void
    {
        $this->user->update(['minimum_cash_buffer' => 1000]);
        $account = $this->account($this->user, 5000);

        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Electric bill',
            'amount' => 500,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $payday = app(PaydayService::class)->build($this->user, Carbon::parse('2026-12-22'));

        $this->assertTrue($payday['has_schedule']);
        $this->assertSame('schedule', $payday['source']);
        $this->assertSame('2027-01-10', $payday['next_payday']);
        $this->assertSame(19, $payday['days_until']);
        $this->assertEquals(2000.0, $payday['expected_income']);
        $this->assertEquals(5000.0, $payday['available_balance']);
        $this->assertEquals(500.0, $payday['obligations_total']);
        $this->assertCount(1, $payday['obligations_before_payday']);

        // 5000 - 500 bills - 1000 buffer = 3500 over 19 days = 184.21 per day.
        $this->assertEquals(3500.0, $payday['safe_to_spend_total']);
        $this->assertEquals(184.21, $payday['safe_to_spend_per_day']);
        $this->assertEquals(6500.0, $payday['projected_balance_after_payday']);
        $this->assertSame('low', $payday['risk']);
        $this->assertNotEmpty($payday['assumptions']);
        $this->assertSame('2027-01-10', $payday['next_paydays'][0]['date']);
    }

    public function test_payday_flags_shortfall_when_bills_exceed_available_balance(): void
    {
        $this->account($this->user, 100);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 1000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Rent',
            'amount' => 500,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $payday = app(PaydayService::class)->build($this->user, Carbon::parse('2026-12-22'));

        $this->assertSame('high', $payday['risk']);
        $this->assertEquals(0.0, $payday['safe_to_spend_total']);
        $this->assertStringContainsString('exceed your available balance', $payday['warnings'][0]);
    }

    public function test_forecast_uses_payday_schedules_without_double_counting_recurring_income(): void
    {
        $this->account($this->user, 1000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Old salary entry',
            'amount' => 500,
            'type' => 'income',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-22'));

        $this->assertTrue($forecast['uses_payday_schedules']);
        // Only the schedule's Jan 10 occurrence falls in the next 30 days.
        $this->assertEquals(2000.0, $forecast['expected_income']);
        $this->assertArrayHasKey('confidence', $forecast);
        $this->assertArrayHasKey('confidence_label', $forecast);
        $this->assertArrayHasKey('fixed_expenses', $forecast);
        $this->assertArrayHasKey('variable_expenses', $forecast);
    }

    public function test_payday_schedule_crud_and_validation_and_ownership(): void
    {
        $this->actingAs($this->user)->get(route('payday'))->assertOk();

        // Weekly schedule requires a next pay date.
        $this->actingAs($this->user)
            ->post('/payday-schedules', [
                'name' => 'Weekly gig',
                'amount' => 500,
                'frequency' => 'weekly',
            ])
            ->assertSessionHasErrors('next_pay_date');

        $response = $this->actingAs($this->user)
            ->post('/payday-schedules', [
                'name' => 'Salary',
                'amount' => 2000,
                'frequency' => 'monthly',
                'day_of_month' => 15,
                'is_active' => true,
            ]);
        $response->assertRedirect();

        $schedule = PaydaySchedule::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(15, $schedule->day_of_month);
        $this->assertNotNull($schedule->next_pay_date);

        $this->actingAs($this->user)
            ->patch("/payday-schedules/{$schedule->id}", [
                'name' => 'Salary updated',
                'amount' => 2500,
                'frequency' => 'semi_monthly',
                'day_of_month' => 15,
                'second_day_of_month' => 30,
                'is_active' => true,
            ])
            ->assertRedirect();
        $schedule->refresh();
        $this->assertSame('Salary updated', $schedule->name);
        $this->assertSame('semi_monthly', $schedule->frequency);
        $this->assertSame(30, $schedule->second_day_of_month);

        $other = User::factory()->create();
        $this->actingAs($other)
            ->patch("/payday-schedules/{$schedule->id}", [
                'name' => 'Hijack',
                'amount' => 1,
                'frequency' => 'monthly',
                'day_of_month' => 1,
            ])
            ->assertForbidden();
        $this->actingAs($other)
            ->delete("/payday-schedules/{$schedule->id}")
            ->assertForbidden();

        $this->actingAs($this->user)
            ->delete("/payday-schedules/{$schedule->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('payday_schedules', ['id' => $schedule->id]);
    }

    public function test_payday_and_settings_pages_render_expected_props_for_authenticated_user(): void
    {
        $payday = $this->actingAs($this->user)->get(route('payday'));
        $payday->assertOk();
        $paydayProps = $payday->original->getData()['page']['props'];
        $this->assertArrayHasKey('payday', $paydayProps);
        $this->assertArrayHasKey('schedules', $paydayProps);
        $this->assertArrayHasKey('dataQuality', $paydayProps);

        $currency = $this->actingAs($this->user)->get(route('settings.currency.edit'));
        $currency->assertOk();
        $this->assertArrayHasKey('usedCurrencies', $currency->original->getData()['page']['props']);

        $ai = $this->actingAs($this->user)->get(route('settings.ai.edit'));
        $ai->assertOk();
        $this->assertArrayHasKey('status', $ai->original->getData()['page']['props']);
    }

    public function test_guests_are_redirected_from_new_pages(): void
    {
        $this->get(route('payday'))->assertRedirect(route('login'));
        $this->get(route('settings.currency.edit'))->assertRedirect(route('login'));
        $this->get(route('settings.ai.edit'))->assertRedirect(route('login'));
        $this->post('/payday-schedules', [])->assertRedirect(route('login'));
    }

    // ─── Phase 5: AI Copilot safety & controls ──────────────────

    public function test_ai_settings_store_key_encrypted_and_never_expose_it(): void
    {
        $secret = 'sk-test-secret-value-12345';

        $this->actingAs($this->user)
            ->patch(route('settings.ai.update'), [
                'api_endpoint' => 'https://api.openai.com/v1',
                'api_key' => $secret,
                'model' => 'test-model',
                'timeout' => 15,
                'max_tokens' => 700,
                'temperature' => 0.1,
                'daily_message_limit' => 25,
                'is_enabled' => true,
            ])
            ->assertRedirect();

        $setting = AiSetting::where('user_id', $this->user->id)->firstOrFail();
        $this->assertNotSame($secret, $setting->getRawOriginal('api_key'));
        $this->assertSame($secret, $setting->api_key);

        $page = $this->actingAs($this->user)->get(route('settings.ai.edit'));
        $page->assertOk();
        $props = $page->original->getData()['page']['props'];
        $this->assertTrue($props['hasUserKey']);
        $this->assertTrue($props['status']['configured']);
        $this->assertSame('user', $props['status']['source']);
        $this->assertArrayNotHasKey('api_key', $props['values']);
        $this->assertStringNotContainsString($secret, $page->getContent());

        $this->actingAs($this->user)
            ->delete(route('settings.ai.key.destroy'))
            ->assertRedirect();
        $this->assertNull($setting->fresh()->api_key);
    }

    public function test_copilot_payday_question_answers_with_verified_local_calculations_when_no_ai_is_configured(): void
    {
        config(['services.ai.key' => null]);
        $this->user->update(['minimum_cash_buffer' => 1000]);
        $this->account($this->user, 5000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'How much can I spend before payday?',
            ])
            ->assertRedirect();

        $conversation = AiConversation::where('user_id', $this->user->id)->firstOrFail();
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('offline', $metadata['source']);
        $this->assertSame('payday', $metadata['intent']);
        $this->assertNotEmpty($metadata['figures']);
        $this->assertNotEmpty($metadata['assumptions']);
        $this->assertSame([], $metadata['supporting_records']);
        $this->assertArrayHasKey('period', $metadata);
        $this->assertStringContainsString('safely spend', $assistant->content);
        $this->assertStringContainsString('next payday', $assistant->content);
        $this->assertStringContainsString('Jan 10, 2027', $assistant->content);
    }

    public function test_copilot_falls_back_with_a_clear_notice_when_provider_fails(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
        Http::fake([
            '*' => Http::response(['error' => 'server error'], 500),
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'What is my balance this month?',
            ])
            ->assertRedirect();

        $conversation = AiConversation::where('user_id', $this->user->id)->firstOrFail();
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('offline', $metadata['source']);
        $this->assertSame('provider_error', $metadata['fallback_reason']);
        $this->assertStringContainsString('AI provider is unavailable', $metadata['notice']);
        $this->assertStringContainsString('verified local calculations', $metadata['notice']);
        $this->assertTrue($metadata['ai_enabled']);
        Http::assertSentCount(1);
    }

    public function test_copilot_daily_limit_falls_back_without_calling_provider(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 1,
        ]);
        Http::fake();

        $conversation = AiConversation::create([
            'user_id' => $this->user->id,
            'title' => 'Existing chat',
        ]);
        $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Earlier question',
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'Am I spending too much?',
                'conversation_id' => $conversation->id,
            ])
            ->assertRedirect();

        $assistant = $conversation->messages()->where('role', 'assistant')->latest('id')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('offline', $metadata['source']);
        $this->assertSame('daily_limit', $metadata['fallback_reason']);
        $this->assertStringContainsString('daily AI message limit', $metadata['notice']);
        Http::assertNothingSent();
    }

    public function test_copilot_accepts_ai_reply_when_figures_match_verified_calculations(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
        $this->user->update(['minimum_cash_buffer' => 1000]);
        $this->account($this->user, 5000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 10,
            'next_pay_date' => '2026-12-10',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'answer' => 'You can safely spend about ₱210.52 per day until your next payday on Jan 10, 2027.',
                            'explanation' => 'Your available balance is ₱5,000.00 and bills before payday are ₱0.00.',
                            'figures' => [
                                ['label' => 'Safe to spend / day', 'value' => '₱210.52'],
                                ['label' => 'Next payday', 'value' => 'Jan 10, 2027'],
                            ],
                            'actions' => [],
                            'risks' => [],
                            'assumptions' => [],
                            'suggested_questions' => [],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'How much can I spend before payday?',
            ])
            ->assertRedirect();

        $conversation = AiConversation::where('user_id', $this->user->id)->firstOrFail();
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('ai', $metadata['source']);
        $this->assertNull($metadata['fallback_reason']);
        $this->assertStringContainsString('210.52', $assistant->content);
        Http::assertSentCount(1);
    }

    public function test_copilot_falls_back_to_local_answer_when_ai_figures_conflict(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
        $this->account($this->user, 1000);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'answer' => 'Your wallet balance is ₱999,999.00.',
                            'explanation' => 'You have plenty of money.',
                            'figures' => [
                                ['label' => 'Wallet balance', 'value' => '₱999,999.00'],
                            ],
                            'actions' => [],
                            'risks' => [],
                            'assumptions' => [],
                            'suggested_questions' => [],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'What is my wallet balance?',
            ])
            ->assertRedirect();

        $conversation = AiConversation::where('user_id', $this->user->id)->firstOrFail();
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('offline', $metadata['source']);
        $this->assertSame('validation_failed', $metadata['fallback_reason']);
        $this->assertStringContainsString('did not match the verified calculations', $metadata['notice']);
        $this->assertStringContainsString('verified local calculations', $metadata['notice']);
        $this->assertStringNotContainsString('999,999', $assistant->content);
        $this->assertStringContainsString('1,000.00', $assistant->content);
    }

    public function test_payday_uses_the_users_local_calendar_date(): void
    {
        $this->account($this->user, 1000);
        PaydaySchedule::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 22,
            'next_pay_date' => '2026-12-22',
            'is_active' => true,
        ]);

        // 23:30 UTC on Dec 22 is already Dec 23 in Asia/Manila.
        Carbon::setTestNow('2026-12-22 23:30:00');

        $page = $this->actingAs($this->user)
            ->withUnencryptedCookie('user_timezone', 'Asia/Manila')
            ->get(route('payday'));
        $page->assertOk();
        $payday = $page->original->getData()['page']['props']['payday'];

        $this->assertSame('2026-12-23', $payday['as_of']);
        $this->assertSame('2027-01-22', $payday['next_payday']);
        $this->assertSame(30, $payday['days_until']);
    }

    public function test_copilot_rejects_another_users_conversation(): void
    {
        $other = User::factory()->create();
        $conversation = AiConversation::create([
            'user_id' => $other->id,
            'title' => 'Other user chat',
        ]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'Hello',
                'conversation_id' => $conversation->id,
            ])
            ->assertNotFound();
    }

    public function test_copilot_conversation_destroy_rejects_cross_user(): void
    {
        $other = User::factory()->create();
        $conversation = AiConversation::create([
            'user_id' => $other->id,
            'title' => 'Other user chat',
        ]);

        $this->actingAs($this->user)
            ->delete(route('copilot.conversations.destroy', $conversation))
            ->assertForbidden();

        // Conversation should still exist (owner cannot delete another user's conversation via cross-user test,
        // but the test just verifies the forbidden response doesn't delete it).
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversation->id]);
    }

    public function test_ai_settings_reject_non_public_or_non_https_endpoints(): void
    {
        $invalid = [
            'http://api.openai.com/v1',
            'https://localhost/v1',
            'https://127.0.0.1/v1',
            'https://10.0.0.5/v1',
            'https://169.254.169.254/latest',
            'https://[::1]/v1',
            'https://user:pass@api.openai.com/v1',
            'https://service.internal/v1',
            'https://intranet/v1',
            'ftp://api.openai.com/v1',
        ];

        foreach ($invalid as $endpoint) {
            $this->actingAs($this->user)
                ->patch(route('settings.ai.update'), [
                    'api_endpoint' => $endpoint,
                ])
                ->assertSessionHasErrors('api_endpoint');
        }

        $this->assertDatabaseCount('ai_settings', 0);

        $this->actingAs($this->user)
            ->patch(route('settings.ai.update'), [
                'api_endpoint' => 'https://api.openai.com/v1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('https://api.openai.com/v1', AiSetting::where('user_id', $this->user->id)->firstOrFail()->api_endpoint);
    }

    public function test_copilot_refuses_to_call_a_non_public_endpoint(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'http://127.0.0.1:8080/v1',
            'services.ai.model' => 'test-model',
        ]);
        Http::fake();

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'What is my balance this month?',
            ])
            ->assertRedirect();

        $conversation = AiConversation::where('user_id', $this->user->id)->firstOrFail();
        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $metadata = $assistant->metadata;

        $this->assertSame('offline', $metadata['source']);
        $this->assertSame('provider_error', $metadata['fallback_reason']);
        Http::assertNothingSent();
    }

    public function test_copilot_ignores_a_stored_non_public_user_endpoint(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
        AiSetting::create([
            'user_id' => $this->user->id,
            'api_endpoint' => 'http://169.254.169.254/v1',
            'is_enabled' => true,
        ]);
        Http::fake(['*' => Http::response('Server error', 500)]);

        $this->actingAs($this->user)
            ->post(route('copilot.messages'), [
                'message' => 'What is my balance this month?',
            ])
            ->assertRedirect();

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.openai.com/v1'));
    }
}
