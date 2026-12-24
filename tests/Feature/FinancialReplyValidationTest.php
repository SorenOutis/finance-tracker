<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Income;
use App\Models\User;
use App\Services\Ai\FinancialContextService;
use App\Services\Ai\FinancialCopilotService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinancialReplyValidationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create([
            'base_currency' => 'PHP',
            'minimum_cash_buffer' => 0,
        ]);
        $this->account = Account::create([
            'user_id' => $this->user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'initial_balance' => 5000,
            'currency' => 'PHP',
        ]);
        Income::create([
            'user_id' => $this->user->id,
            'account_id' => $this->account->id,
            'amount' => 5000,
            'date' => '2026-12-05',
            'category' => 'Salary',
        ]);
        Expense::create([
            'user_id' => $this->user->id,
            'account_id' => $this->account->id,
            'amount' => 2000,
            'date' => '2026-12-10',
            'category' => 'Food',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'answer' => 'Your balance is ₱8,000.00.',
            'explanation' => 'This uses your recorded wallet balance.',
            'figures' => [['label' => 'Balance', 'value' => '₱8,000.00']],
            'actions' => ['Keep tracking your expenses.'],
            'risks' => [],
            'assumptions' => ['Based on your recorded data.'],
            'suggested_questions' => ['How much did I save this month?'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function askWithAi(array $payload, string $question = 'What is my balance?'): array
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode($payload)],
                ]],
            ], 200),
        ]);

        return app(FinancialCopilotService::class)->ask($this->user, $question)['reply'];
    }

    public function test_verified_structured_reply_is_accepted(): void
    {
        $reply = $this->askWithAi($this->payload());

        $this->assertSame('ai', $reply['source']);
        $this->assertNull($reply['fallback_reason']);
    }

    public function test_answer_amount_must_match_the_named_metric(): void
    {
        // ₱8,000 is the balance, not the recorded income (₱5,000).
        $reply = $this->askWithAi($this->payload([
            'answer' => 'Your income is ₱8,000.00.',
            'explanation' => 'Based on your recorded wallet balance.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_explanation_amount_must_match_the_named_metric(): void
    {
        $reply = $this->askWithAi($this->payload([
            'explanation' => 'Your monthly income is ₱8,000.00.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_figures_amount_must_match_the_figure_label_metric(): void
    {
        $reply = $this->askWithAi($this->payload([
            'figures' => [['label' => 'Income', 'value' => '₱8,000.00']],
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_actions_amount_must_match_the_named_metric(): void
    {
        $reply = $this->askWithAi($this->payload([
            'actions' => ['Set aside ₱8,000.00 for savings.'],
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_risks_amount_must_match_the_named_metric(): void
    {
        $reply = $this->askWithAi($this->payload([
            'risks' => ['Your expenses could rise to ₱8,000.00.'],
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_assumptions_amount_must_match_the_named_metric(): void
    {
        $reply = $this->askWithAi($this->payload([
            'assumptions' => ['Assumes monthly income of ₱8,000.00.'],
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_suggested_questions_amount_must_match_verified_values(): void
    {
        $reply = $this->askWithAi($this->payload([
            'suggested_questions' => ['Should I buy a ₱8,000.00 car?'],
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_wrong_currency_is_rejected(): void
    {
        $reply = $this->askWithAi($this->payload([
            'answer' => 'Your balance is $8,000.00.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_wrong_currency_code_in_explanation_is_rejected(): void
    {
        $reply = $this->askWithAi($this->payload([
            'explanation' => 'Your recorded wallet balance is 8,000.00 USD.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_wrong_percentage_for_savings_rate_is_rejected(): void
    {
        $reply = $this->askWithAi($this->payload([
            'answer' => 'Your savings rate is 50.0%.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_wrong_reporting_month_is_rejected(): void
    {
        $reply = $this->askWithAi($this->payload([
            'answer' => 'Your balance in March 2026 is ₱8,000.00.',
        ]));

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_wrong_forecast_horizon_is_rejected(): void
    {
        $context = app(FinancialContextService::class)->retrieve($this->user, 'What is my projected balance?');
        $projected = number_format((float) $context['context']['forecast_summary']['projected_balance'], 2);

        $reply = $this->askWithAi($this->payload([
            'answer' => 'Your projected balance in 90 days is ₱'.$projected.'.',
        ]), 'What is my projected balance?');

        $this->assertSame('offline', $reply['source']);
        $this->assertSame('validation_failed', $reply['fallback_reason']);
    }

    public function test_non_financial_numeric_references_are_preserved(): void
    {
        $reply = $this->askWithAi($this->payload([
            'actions' => ['Review your top 3 largest categories.'],
            'risks' => ['Spending may vary over the next 2 weeks.'],
            'assumptions' => ['The 30-day forecast uses your recorded data.'],
            'suggested_questions' => ['Show your top 5 transactions.'],
        ]));

        $this->assertSame('ai', $reply['source']);
        $this->assertNull($reply['fallback_reason']);
    }
}
