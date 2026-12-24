<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\FinancialGoal;
use App\Models\Income;
use App\Models\Liability;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Ai\FinancialContextService;
use App\Services\Ai\FinancialCopilotService;
use App\Services\Finance\DebtService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\ForecastService;
use App\Services\Finance\InsightsService;
use App\Services\Finance\SimulationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinancialIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(User $user, float $initial = 0): Account
    {
        return Account::create([
            'user_id' => $user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'initial_balance' => $initial,
        ]);
    }

    // ─── Forecast accuracy ──────────────────────────────────────

    public function test_forecast_projects_balance_from_balance_recurring_items_and_variable_spend(): void
    {
        $this->account($this->user, 1000);

        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Internet',
            'amount' => 300,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Salary',
            'amount' => 500,
            'type' => 'income',
            'frequency' => 'monthly',
            'next_due_date' => '2027-01-01',
            'is_active' => true,
        ]);
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 600,
            'date' => '2026-12-20',
            'category' => 'Food',
        ]);

        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));

        // The Internet bill was not recorded, so all trailing 600 stays variable / 30 days = 20 per day.
        // Fixed expenses add the scheduled 300 bill once.
        $this->assertEquals(1000.0, $forecast['starting_balance']);
        $this->assertEquals(500.0, $forecast['expected_income']);
        $this->assertEquals(900.0, $forecast['expected_expenses']);
        $this->assertEquals(600.0, $forecast['projected_balance']);
        $this->assertEquals(20.0, $forecast['daily_variable_spend']);
        $this->assertEquals('medium', $forecast['risk']);
        $this->assertCount(31, $forecast['series']);
        $this->assertNotEmpty($forecast['assumptions']);
        $this->assertTrue($forecast['has_sufficient_data']);
    }

    public function test_forecast_flags_negative_balance_dates_as_high_risk(): void
    {
        $this->account($this->user, 0);

        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Rent',
            'amount' => 500,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));

        $this->assertSame('high', $forecast['risk']);
        $this->assertContains('2026-12-25', $forecast['negative_balance_dates']);
        $this->assertLessThan(0, $forecast['lowest_balance']);
    }

    public function test_forecast_reports_limited_history_for_empty_user(): void
    {
        $forecast = app(ForecastService::class)->forecast($this->user, 7, Carbon::parse('2026-12-21'));

        $this->assertFalse($forecast['has_sufficient_data']);
        $this->assertEquals(0.0, $forecast['projected_balance']);
        $this->assertTrue(collect($forecast['assumptions'])->contains(fn ($line) => str_contains($line, 'Limited spending history')));
    }

    public function test_forecast_never_includes_another_users_data(): void
    {
        $other = User::factory()->create();
        $this->account($other, 99999);
        RecurringTransaction::create([
            'user_id' => $other->id,
            'name' => 'Other Rent',
            'amount' => 50000,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-25',
            'is_active' => true,
        ]);

        $forecast = app(ForecastService::class)->forecast($this->user, 30, Carbon::parse('2026-12-21'));

        $this->assertEquals(0.0, $forecast['starting_balance']);
        $this->assertEquals(0.0, $forecast['expected_expenses']);
    }

    // ─── Spending insights ──────────────────────────────────────

    public function test_insights_use_real_data_for_category_changes_and_budget_overrun(): void
    {
        Budget::create(['user_id' => $this->user->id, 'monthly_limit' => 800]);
        Expense::create(['user_id' => $this->user->id, 'amount' => 500, 'date' => '2026-11-15', 'category' => 'Food']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 1000, 'date' => '2026-12-15', 'category' => 'Food']);

        $insights = app(InsightsService::class)->forUser($this->user, Carbon::parse('2026-12-21'));
        $ids = array_column($insights, 'id');

        $this->assertContains('category-increase-food', $ids);
        $this->assertContains('budget-over', $ids);
        $food = collect($insights)->firstWhere('id', 'category-increase-food');
        $this->assertStringContainsString('100%', $food['title']);
        $this->assertStringContainsString('₱1,000.00', $food['message']);
        $this->assertStringContainsString('₱500.00', $food['message']);
    }

    public function test_insights_detect_unusual_expense_duplicates_and_recurring_total(): void
    {
        foreach ([100, 120, 110, 105] as $index => $amount) {
            Expense::create(['user_id' => $this->user->id, 'amount' => $amount, 'date' => '2026-12-1'.($index + 1), 'category' => 'Food']);
        }
        Expense::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-10', 'category' => 'Electronics']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 150, 'date' => '2026-12-12', 'category' => 'Transport']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 150, 'date' => '2026-12-13', 'category' => 'Transport']);

        RecurringTransaction::create(['user_id' => $this->user->id, 'name' => 'Spotify', 'amount' => 149, 'type' => 'expense', 'frequency' => 'monthly', 'next_due_date' => '2026-12-25', 'is_active' => true]);
        RecurringTransaction::create(['user_id' => $this->user->id, 'name' => 'Internet', 'amount' => 999, 'type' => 'expense', 'frequency' => 'monthly', 'next_due_date' => '2026-12-28', 'is_active' => true]);

        $insights = app(InsightsService::class)->forUser($this->user, Carbon::parse('2026-12-21'));
        $ids = array_column($insights, 'id');

        $this->assertTrue(collect($ids)->contains(fn ($id) => str_starts_with($id, 'unusual-')));
        $this->assertTrue(collect($ids)->contains(fn ($id) => str_starts_with($id, 'possible-duplicate')));
        $this->assertContains('recurring-total', $ids);
        $recurring = collect($insights)->firstWhere('id', 'recurring-total');
        $this->assertStringContainsString('₱1,148.00', $recurring['title']);
    }

    public function test_insights_for_empty_user_are_empty_and_never_fabricated(): void
    {
        $insights = app(InsightsService::class)->forUser($this->user, Carbon::parse('2026-12-21'));

        $this->assertSame([], $insights);
    }

    // ─── Simulation ─────────────────────────────────────────────

    public function test_simulation_calculates_scenario_against_baseline(): void
    {
        $this->account($this->user, 1000);
        Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 3000, 'date' => '2026-12-10']);

        $simulation = app(SimulationService::class)->simulate($this->user, [
            'months' => 3,
            'monthly_savings' => 1000,
        ], Carbon::parse('2026-12-21'));

        $this->assertEquals(7000.0, $simulation['summary']['baseline_final_balance']);
        $this->assertEquals(10000.0, $simulation['summary']['scenario_final_balance']);
        $this->assertEquals(3000.0, $simulation['summary']['difference']);
        $this->assertTrue($simulation['is_simulation']);
        $this->assertCount(4, $simulation['series']);
        $this->assertNull($simulation['inputs']['category_cut_category']);
    }

    public function test_simulation_applies_one_time_purchase_and_tracks_negative_months(): void
    {
        $this->account($this->user, 500);
        Income::create(['user_id' => $this->user->id, 'amount' => 1000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 1000, 'date' => '2026-12-10']);

        $simulation = app(SimulationService::class)->simulate($this->user, [
            'months' => 2,
            'one_time_purchase' => 600,
        ], Carbon::parse('2026-12-21'));

        $this->assertEquals(-100.0, $simulation['summary']['scenario_final_balance']);
        $this->assertEquals(2, $simulation['summary']['negative_months']);
    }

    public function test_simulation_treats_extra_debt_payment_as_monthly_outflow(): void
    {
        $this->account($this->user, 1000);
        Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 3000, 'date' => '2026-12-10']);

        $simulation = app(SimulationService::class)->simulate($this->user, [
            'months' => 3,
            'extra_debt_payment' => 500,
        ], Carbon::parse('2026-12-21'));

        $this->assertEquals(3500.0, $simulation['summary']['monthly_expenses']);
        $this->assertEquals(5500.0, $simulation['summary']['scenario_final_balance']);
        $this->assertEquals(-1500.0, $simulation['summary']['difference']);
    }

    // ─── Debt intelligence ──────────────────────────────────────

    public function test_debt_service_compares_snowball_and_avalanche(): void
    {
        Liability::create(['user_id' => $this->user->id, 'name' => 'Card A', 'amount' => 1000, 'interest_rate' => 5, 'minimum_payment' => 50]);
        Liability::create(['user_id' => $this->user->id, 'name' => 'Card B', 'amount' => 1000, 'interest_rate' => 20, 'minimum_payment' => 50]);

        $comparison = app(DebtService::class)->compare($this->user, 0);

        $this->assertTrue($comparison['has_debts']);
        $this->assertNotNull($comparison['snowball']);
        $this->assertNotNull($comparison['avalanche']);
        $this->assertLessThanOrEqual($comparison['snowball']['total_interest'], $comparison['avalanche']['total_interest']);
        $this->assertSame('avalanche', $comparison['recommendation']);

        $withExtra = app(DebtService::class)->compare($this->user, 50000);
        $this->assertLessThanOrEqual($comparison['avalanche']['months'], $withExtra['avalanche']['months']);
    }

    // ─── Context retrieval ──────────────────────────────────────

    public function test_context_retrieval_only_returns_relevant_slices(): void
    {
        $this->account($this->user, 10000);
        Expense::create(['user_id' => $this->user->id, 'amount' => 250, 'date' => '2026-12-10', 'category' => 'Food', 'description' => 'Lunch at a very specific restaurant']);

        $context = app(FinancialContextService::class)->retrieve($this->user, 'Can I afford a ₱15,000 purchase?');

        $this->assertContains('affordability', $context['used']);
        $this->assertArrayHasKey('affordability', $context['context']);
        $this->assertArrayNotHasKey('spending', $context['context']);
        $this->assertArrayNotHasKey('recent_transactions', $context['context']);
        $this->assertStringNotContainsString('very specific restaurant', json_encode($context['context']));
    }

    // ─── Copilot ────────────────────────────────────────────────

    public function test_copilot_offline_fallback_answers_from_calculations_and_persists_messages(): void
    {
        $this->account($this->user, 10000);
        Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 2000, 'date' => '2026-12-10', 'category' => 'Food']);

        config(['services.ai.key' => null]);
        $result = app(FinancialCopilotService::class)->ask($this->user, 'How much money did I save this month?');

        $this->assertSame('offline', $result['reply']['source']);
        $this->assertStringContainsString('₱3,000.00', $result['reply']['answer']);
        $this->assertNotEmpty($result['reply']['figures']);
        $this->assertSame($this->user->id, $result['conversation']->user_id);
        $this->assertDatabaseHas('ai_messages', ['ai_conversation_id' => $result['conversation']->id, 'role' => 'user']);
        $this->assertDatabaseHas('ai_messages', ['ai_conversation_id' => $result['conversation']->id, 'role' => 'assistant']);
    }

    public function test_copilot_affordability_answer_is_grounded_in_balance(): void
    {
        $this->account($this->user, 10000);
        config(['services.ai.key' => null]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'Can I afford a ₱15,000 purchase?');

        $this->assertStringContainsString('may not fit', $result['reply']['answer']);
        $labels = array_column($result['reply']['figures'], 'label');
        $this->assertContains('Balance after purchase', $labels);
        $after = collect($result['reply']['figures'])->firstWhere('label', 'Balance after purchase');
        $this->assertSame('₱-5,000.00', $after['value']);
    }

    public function test_copilot_suggests_largest_expense_categories_to_reduce(): void
    {
        $this->account($this->user, 10000);
        Expense::create(['user_id' => $this->user->id, 'amount' => 600, 'date' => '2026-12-10', 'category' => 'Grocery']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 150, 'date' => '2026-12-11', 'category' => 'Dining']);
        config(['services.ai.key' => null]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'What expenses should I reduce?');

        $this->assertStringContainsString('Grocery', $result['reply']['answer']);
        $this->assertStringContainsString('₱600.00', $result['reply']['answer']);
        $this->assertStringContainsString('₱60.00', $result['reply']['explanation']);
    }

    public function test_copilot_conversation_list_uses_latest_message_as_preview(): void
    {
        $conversation = AiConversation::create([
            'user_id' => $this->user->id,
            'title' => 'Spending chat',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'First question',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Latest answer from the copilot',
        ]);

        $response = $this->actingAs($this->user)->get('/copilot');
        $response->assertOk();

        $props = $response->original->getData()['page']['props'];
        $row = collect($props['conversations'])->firstWhere('id', $conversation->id);

        $this->assertSame('Spending chat', $row['title']);
        $this->assertSame('Latest answer from the copilot', $row['preview']);
    }

    public function test_copilot_active_conversation_returns_messages_in_chronological_order(): void
    {
        $conversation = AiConversation::create([
            'user_id' => $this->user->id,
            'title' => 'Ordered chat',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'First message',
        ]);
        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Second message',
        ]);

        $response = $this->actingAs($this->user)->get('/copilot?conversation='.$conversation->id);
        $response->assertOk();

        $active = $response->original->getData()['page']['props']['activeConversation'];

        $this->assertSame($conversation->id, $active['id']);
        $this->assertCount(2, $active['messages']);
        $this->assertSame('First message', $active['messages'][0]['content']);
        $this->assertSame('Second message', $active['messages'][1]['content']);
    }

    public function test_copilot_uses_configured_ai_provider_and_parses_structured_reply(): void
    {
        $this->account($this->user, 10000);
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'answer' => 'Your balance is ₱10,000.00.',
                            'explanation' => 'Based on your recorded wallet balance.',
                            'figures' => [['label' => 'Balance', 'value' => '₱10,000.00']],
                            'actions' => ['Keep tracking expenses.'],
                            'risks' => [],
                            'suggested_questions' => ['Where does my money go?'],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'What is my balance?');

        $this->assertSame('ai', $result['reply']['source']);
        $this->assertSame('Your balance is ₱10,000.00.', $result['reply']['answer']);
        $this->assertSame('Balance', $result['reply']['figures'][0]['label']);
        $this->assertTrue($result['reply']['ai_enabled']);

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $payload['model'] === 'test-model'
                && str_contains($payload['messages'][1]['content'], 'Verified financial context')
                && str_contains($payload['messages'][1]['content'], 'total_wallet_balance');
        });
    }

    public function test_copilot_falls_back_to_offline_when_provider_fails(): void
    {
        $this->account($this->user, 10000);
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
        ]);
        Http::fake(['*' => Http::response('Server error', 500)]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'How much money did I save this month?');

        $this->assertSame('offline', $result['reply']['source']);
        $this->assertTrue($result['reply']['ai_enabled']);
        $this->assertNotSame('', $result['reply']['answer']);
    }

    // ─── Pages and endpoints ────────────────────────────────────

    public function test_new_intelligence_pages_require_authentication(): void
    {
        foreach (['/copilot', '/insights', '/forecast', '/simulator'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_intelligence_pages_render_for_authenticated_users(): void
    {
        $this->account($this->user, 2500);
        Expense::create(['user_id' => $this->user->id, 'amount' => 300, 'date' => '2026-12-10', 'category' => 'Food']);

        $copilot = $this->actingAs($this->user)->get('/copilot');
        $copilot->assertOk();
        $copilotProps = $copilot->original->getData()['page']['props'];
        $this->assertArrayHasKey('suggestedQuestions', $copilotProps);
        $this->assertArrayHasKey('aiEnabled', $copilotProps);
        $this->assertArrayHasKey('conversations', $copilotProps);

        $insights = $this->actingAs($this->user)->get('/insights');
        $insights->assertOk();
        $this->assertArrayHasKey('insights', $insights->original->getData()['page']['props']);

        $forecast = $this->actingAs($this->user)->get('/forecast?days=60');
        $forecast->assertOk();
        $forecastProps = $forecast->original->getData()['page']['props'];
        $this->assertSame(60, $forecastProps['days']);
        $this->assertSame(60, $forecastProps['forecast']['days']);
        $this->assertArrayHasKey('debt', $forecastProps);

        $simulator = $this->actingAs($this->user)->get('/simulator');
        $simulator->assertOk();
        $this->assertArrayHasKey('simulation', $simulator->original->getData()['page']['props']);
    }

    public function test_forecast_page_falls_back_to_30_days_for_invalid_period(): void
    {
        $response = $this->actingAs($this->user)->get('/forecast?days=999');

        $response->assertOk();
        $this->assertSame(30, $response->original->getData()['page']['props']['days']);
    }

    public function test_dashboard_includes_intelligence_props(): void
    {
        Expense::create(['user_id' => $this->user->id, 'amount' => 300, 'date' => '2026-12-10', 'category' => 'Food']);

        $response = $this->actingAs($this->user)->get(route('dashboard'));
        $props = $response->original->getData()['page']['props'];

        $this->assertArrayHasKey('intelligence', $props);
        $this->assertArrayHasKey('insights', $props['intelligence']);
        $this->assertArrayHasKey('forecast', $props['intelligence']);
        $this->assertArrayHasKey('aiEnabled', $props['intelligence']);
        $this->assertNotEmpty($props['intelligence']['insights']);
    }

    public function test_copilot_message_endpoint_validates_and_redirects_to_conversation(): void
    {
        config(['services.ai.key' => null]);

        $this->actingAs($this->user)
            ->post('/copilot/messages', [])
            ->assertSessionHasErrors('message');

        $this->actingAs($this->user)
            ->post('/copilot/messages', ['message' => 'Am I spending more than I earn?'])
            ->assertRedirect();

        $this->assertDatabaseCount('ai_conversations', 1);
        $this->assertDatabaseCount('ai_messages', 2);
    }

    public function test_copilot_blocks_access_to_another_users_conversation(): void
    {
        $other = User::factory()->create();
        $conversation = AiConversation::create(['user_id' => $other->id, 'title' => 'Private']);

        $this->actingAs($this->user)
            ->post('/copilot/messages', [
                'message' => 'Show my spending',
                'conversation_id' => $conversation->id,
            ])
            ->assertNotFound();

        $this->actingAs($this->user)
            ->delete("/copilot/conversations/{$conversation->id}")
            ->assertForbidden();
    }

    public function test_simulator_endpoint_validates_inputs_and_returns_simulation(): void
    {
        $this->account($this->user, 1000);
        Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 3000, 'date' => '2026-12-10']);

        $this->actingAs($this->user)
            ->post('/simulator', ['months' => 0])
            ->assertSessionHasErrors('months');

        $response = $this->actingAs($this->user)->post('/simulator', [
            'months' => 3,
            'monthly_savings' => 1000,
        ]);

        $response->assertOk();
        $props = $response->original->getData()['page']['props'];
        $this->assertEquals(10000.0, $props['simulation']['summary']['scenario_final_balance']);
        $this->assertEquals(3000.0, $props['simulation']['summary']['difference']);
    }

    public function test_snapshot_savings_goal_projection_is_calculated_from_real_data(): void
    {
        FinancialGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Emergency Fund',
            'target_amount' => 12000,
            'current_amount' => 3000,
            'deadline' => '2027-06-30',
        ]);
        Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'date' => '2026-12-05']);
        Expense::create(['user_id' => $this->user->id, 'amount' => 2000, 'date' => '2026-12-10']);

        $snapshot = app(FinancialSnapshotService::class)->build($this->user, Carbon::parse('2026-12-21'));
        $goal = $snapshot['goals'][0];

        $this->assertEquals(9000.0, $goal['remaining']);
        $this->assertEquals(25.0, $goal['progress_percent']);
        $this->assertEquals(1285.72, $goal['required_monthly']);
        $this->assertSame('2027-03-21', $goal['projected_completion']);
    }
}
