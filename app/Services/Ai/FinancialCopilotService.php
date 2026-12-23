<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Rules\PublicHttpsEndpoint;
use App\Services\Finance\DebtService;
use App\Services\Finance\Money;
use App\Services\Finance\SimulationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FinancialCopilotService
{
    public function __construct(
        private readonly FinancialContextService $contexts,
        private readonly SimulationService $simulations,
        private readonly DebtService $debts,
        private readonly AiConfigService $aiConfig,
    ) {}

    public function isAiConfigured(?User $user = null): bool
    {
        if ($user !== null) {
            return $this->aiConfig->isConfigured($user);
        }

        return filled(config('services.ai.key'));
    }

    /**
     * @return array<int, string>
     */
    public function suggestedQuestions(?User $user = null): array
    {
        $symbol = Money::symbol($user?->base_currency ?? 'PHP');

        return [
            'Where does most of my money go?',
            'How much money did I save this month?',
            'Can I afford a '.$symbol.'15,000 purchase?',
            'How much can I safely spend until my next payday?',
            'What expenses should I reduce?',
            'Am I spending more than I earn?',
            'How long will it take me to reach my savings goal?',
            'What happens if I save '.$symbol.'2,000 monthly?',
        ];
    }

    /**
     * @return array{conversation: AiConversation, message: AiMessage, reply: array<string, mixed>}
     */
    public function ask(User $user, string $question, ?AiConversation $conversation = null): array
    {
        $question = trim($question);
        if ($conversation && $conversation->user_id !== $user->id) {
            throw new RuntimeException('Conversation does not belong to this user.');
        }

        $conversation ??= AiConversation::create([
            'user_id' => $user->id,
            'title' => Str::limit($question, 60),
        ]);

        $conversation->messages()->create([
            'role' => 'user',
            'content' => $question,
        ]);

        $retrieval = $this->contexts->retrieve($user, $question);
        $localReply = $this->offlineReply($user, $question, $retrieval);
        $source = 'offline';
        $reply = null;
        $fallbackReason = null;
        $providerError = null;
        $configured = $this->aiConfig->isConfigured($user);

        if ($configured) {
            if (! $this->aiConfig->canSendToday($user)) {
                $fallbackReason = 'daily_limit';
            } else {
                try {
                    $candidate = $this->askProvider(
                        $conversation,
                        $question,
                        $retrieval['context'],
                        $this->aiConfig->settingsFor($user),
                    );

                    if ($this->aiReplyMatchesVerifiedCalculations($candidate, $retrieval, $localReply)) {
                        $reply = $candidate;
                        $source = 'ai';
                    } else {
                        Log::warning('AI copilot reply disagreed with verified calculations; using local calculations.');
                        $fallbackReason = 'validation_failed';
                        $providerError = 'The AI answer did not match the verified calculations.';
                    }
                } catch (Throwable $exception) {
                    Log::warning('AI copilot provider unavailable; using local calculations.', [
                        'error' => $exception->getMessage(),
                    ]);
                    $reply = null;
                    $fallbackReason = 'provider_error';
                    $providerError = 'The AI provider could not be reached or returned an invalid response.';
                }
            }
        } else {
            $fallbackReason = 'not_configured';
        }

        if ($reply === null) {
            $reply = $localReply;
        }

        $verifiedAssumptions = $this->assumptionsFor($retrieval);

        $reply['source'] = $source;
        $reply['ai_enabled'] = $configured;
        $reply['fallback_reason'] = $fallbackReason;
        $reply['provider_error'] = $providerError;
        $reply['notice'] = match ($fallbackReason) {
            'provider_error' => 'The AI provider is unavailable. This answer uses verified local calculations from your recorded data.',
            'daily_limit' => 'Your daily AI message limit is reached. This answer uses verified local calculations from your recorded data.',
            'validation_failed' => 'The AI answer did not match the verified calculations. This answer uses verified local calculations from your recorded data.',
            default => null,
        };
        $reply['intent'] = $retrieval['intent']['primary'] ?? 'overview';
        $reply['period'] ??= $this->periodFor($retrieval);
        $reply['assumptions'] = $verifiedAssumptions !== []
            ? $verifiedAssumptions
            : ($reply['assumptions'] ?? []);
        $reply['supporting_records'] = $retrieval['supporting_records'] ?? [];
        $reply['grounded_on'] = $retrieval['used'];
        $reply['disclaimer'] = 'This is educational information based on your recorded data, not guaranteed financial advice.';

        $assistant = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $reply['answer'],
            'metadata' => $reply,
        ]);

        $conversation->touch();

        return [
            'conversation' => $conversation->fresh(),
            'message' => $assistant,
            'reply' => $reply,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function askProvider(AiConversation $conversation, string $question, array $context, array $settings): array
    {
        $endpoint = rtrim((string) ($settings['endpoint'] ?? ''), '/');
        if ($endpoint === '') {
            throw new RuntimeException('AI endpoint is not configured.');
        }
        if (! PublicHttpsEndpoint::allows($endpoint)) {
            throw new RuntimeException('AI endpoint must be a public HTTPS URL.');
        }
        if (! str_ends_with($endpoint, '/chat/completions')) {
            $endpoint .= '/chat/completions';
        }

        $history = $conversation->messages()
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->reverse()
            ->filter(fn (AiMessage $message) => in_array($message->role, ['user', 'assistant'], true))
            ->map(fn (AiMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->values()
            ->all();

        $currency = (string) ($context['currency'] ?? 'PHP');

        // Replace the last user message with a version that includes the verified context.
        $lastIndex = count($history) - 1;
        if ($lastIndex >= 0 && $history[$lastIndex]['role'] === 'user') {
            $history[$lastIndex]['content'] = "Verified financial context (JSON, all amounts in {$currency}):\n"
                .json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                ."\n\nUser question: ".$question;
        }

        $system = 'You are the AI Financial Copilot inside a personal finance app. '
            .'Use ONLY the verified financial context provided. Never invent transactions, balances, rates, or forecasts. '
            .'Do not perform financial arithmetic by guessing; explain and interpret the calculated figures in the context. '
            ."The user's base currency is {$currency}. "
            .'You cannot move money or change records; only explain and suggest. '
            .'Do not promise guaranteed returns. Keep it concise and practical. '
            .'Reply as strict JSON with keys: answer (short direct answer string), explanation (string), '
            .'figures (array of {label, value} using values from the context), actions (array of short strings), '
            .'risks (array of short strings), assumptions (array of short strings grounded in the context), '
            .'suggested_questions (array of 2-3 short follow-up questions).';

        $response = Http::withToken((string) $settings['key'])
            ->acceptJson()
            ->timeout((int) ($settings['timeout'] ?? 20))
            ->post($endpoint, [
                'model' => $settings['model'] ?? 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ...$history,
                ],
                'max_tokens' => (int) ($settings['max_tokens'] ?? 900),
                'temperature' => (float) ($settings['temperature'] ?? 0.2),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('AI provider returned HTTP '.$response->status());
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('AI provider returned an empty response.');
        }

        return $this->parseAiContent($content);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAiContent(string $content): array
    {
        $cleaned = trim($content);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $cleaned) ?? $cleaned;
        }

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded) && isset($decoded['answer']) && is_string($decoded['answer'])) {
            return [
                'answer' => $decoded['answer'],
                'explanation' => is_string($decoded['explanation'] ?? null) ? $decoded['explanation'] : '',
                'figures' => $this->normaliseFigures($decoded['figures'] ?? []),
                'actions' => $this->normaliseStringList($decoded['actions'] ?? []),
                'risks' => $this->normaliseStringList($decoded['risks'] ?? []),
                'assumptions' => $this->normaliseStringList($decoded['assumptions'] ?? []),
                'suggested_questions' => $this->normaliseStringList($decoded['suggested_questions'] ?? []),
            ];
        }

        $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $cleaned) ?: [])));

        return [
            'answer' => $paragraphs[0] ?? $cleaned,
            'explanation' => count($paragraphs) > 1 ? implode("\n\n", array_slice($paragraphs, 1)) : '',
            'figures' => [],
            'actions' => [],
            'risks' => [],
            'assumptions' => [],
            'suggested_questions' => [],
        ];
    }

    /**
     * @return array<int, array{label:string,value:string}>
     */
    private function normaliseFigures(mixed $figures): array
    {
        if (! is_array($figures)) {
            return [];
        }

        $result = [];
        foreach ($figures as $figure) {
            if (is_array($figure) && isset($figure['label'], $figure['value'])) {
                $result[] = [
                    'label' => (string) $figure['label'],
                    'value' => (string) $figure['value'],
                ];
            }
        }

        return array_slice($result, 0, 6);
    }

    /**
     * @return array<int, string>
     */
    private function normaliseStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_slice(array_map('strval', array_filter($items, 'is_string')), 0, 6));
    }

    /**
     * @param  array<string, mixed>  $retrieval
     */
    private function periodFor(array $retrieval): string
    {
        $primary = $retrieval['intent']['primary'] ?? 'overview';
        if ($primary === 'forecast') {
            return 'Next '.($retrieval['forecast']['days'] ?? 30).' days';
        }
        if ($primary === 'payday' && ($retrieval['payday']['next_payday'] ?? null)) {
            return 'Until '.Carbon::parse($retrieval['payday']['next_payday'])->format('M j, Y');
        }

        return (string) ($retrieval['snapshot']['month']['label'] ?? $retrieval['snapshot']['as_of'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $retrieval
     * @return array<int, string>
     */
    private function assumptionsFor(array $retrieval): array
    {
        $primary = $retrieval['intent']['primary'] ?? 'overview';
        if ($primary === 'payday') {
            return $retrieval['payday']['assumptions'] ?? [];
        }
        if ($primary === 'forecast') {
            return $retrieval['forecast']['assumptions'] ?? [];
        }

        return [];
    }

    /**
     * Confirms that every figure and currency amount in an AI reply matches a
     * number from the verified context or the local calculations. Any mismatch
     * rejects the AI answer so the verified local answer is shown instead.
     *
     * @param  array<string, mixed>  $reply
     * @param  array<string, mixed>  $retrieval
     * @param  array<string, mixed>  $localReply
     */
    private function aiReplyMatchesVerifiedCalculations(array $reply, array $retrieval, array $localReply): bool
    {
        $verified = $this->verifiedNumbers($retrieval, $localReply);

        foreach (($reply['figures'] ?? []) as $figure) {
            if (! is_array($figure)) {
                continue;
            }
            foreach ($this->extractNumbers((string) ($figure['value'] ?? '')) as $number) {
                if (! $this->matchesVerifiedNumber($number, $verified)) {
                    return false;
                }
            }
        }

        foreach (['answer', 'explanation'] as $key) {
            foreach ($this->extractCurrencyAmounts((string) ($reply[$key] ?? '')) as $amount) {
                if (! $this->matchesVerifiedNumber($amount, $verified)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $retrieval
     * @param  array<string, mixed>  $localReply
     * @return array<int, float>
     */
    private function verifiedNumbers(array $retrieval, array $localReply): array
    {
        $numbers = [];
        $collect = function (mixed $value) use (&$collect, &$numbers): void {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $collect($item);
                }

                return;
            }
            if (is_int($value) || is_float($value)) {
                $numbers[] = (float) $value;
            }
        };
        $collect($retrieval['context'] ?? []);

        foreach (($localReply['figures'] ?? []) as $figure) {
            if (is_array($figure)) {
                foreach ($this->extractNumbers((string) ($figure['value'] ?? '')) as $number) {
                    $numbers[] = $number;
                }
            }
        }
        foreach (['answer', 'explanation'] as $key) {
            foreach ($this->extractNumbers((string) ($localReply[$key] ?? '')) as $number) {
                $numbers[] = $number;
            }
        }

        return $numbers;
    }

    /**
     * @return array<int, float>
     */
    private function extractNumbers(string $text): array
    {
        if (! preg_match_all('/-?\d[\d,]*(?:\.\d+)?/', $text, $matches)) {
            return [];
        }

        return array_map(
            fn (string $number): float => (float) str_replace(',', '', $number),
            $matches[0],
        );
    }

    /**
     * @return array<int, float>
     */
    private function extractCurrencyAmounts(string $text): array
    {
        $pattern = '/(?:₱|\$|€|£|¥|₹)\s*-?\d[\d,]*(?:\.\d+)?'
            .'|\b(?:PHP|USD|EUR|GBP|JPY|AUD|CAD|SGD|AED|CNY|INR)\s*-?\d[\d,]*(?:\.\d+)?'
            .'|-?\d[\d,]*(?:\.\d+)?\s*(?:PHP|USD|EUR|GBP|JPY|AUD|CAD|SGD|AED|CNY|INR)\b/i';

        if (! preg_match_all($pattern, $text, $matches)) {
            return [];
        }

        $amounts = [];
        foreach ($matches[0] as $match) {
            foreach ($this->extractNumbers($match) as $number) {
                $amounts[] = $number;
                break;
            }
        }

        return $amounts;
    }

    /**
     * @param  array<int, float>  $verified
     */
    private function matchesVerifiedNumber(float $value, array $verified): bool
    {
        foreach ($verified as $candidate) {
            $tolerance = max(0.01, abs($candidate) * 0.001);
            if (abs($value - $candidate) <= $tolerance) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deterministic answers calculated from verified records when AI is off or unreachable.
     *
     * @param  array<string, mixed>  $retrieval
     * @return array<string, mixed>
     */
    private function offlineReply(User $user, string $question, array $retrieval): array
    {
        $snapshot = $retrieval['snapshot'];
        $forecast = $retrieval['forecast'];
        $payday = $retrieval['payday'] ?? [];

        $q = strtolower($question);
        $has = fn (array $keywords) => collect($keywords)->contains(fn ($keyword) => str_contains($q, $keyword));
        $asOf = Carbon::parse($snapshot['as_of']);
        $month = $snapshot['month'];
        $currency = $user->base_currency ?? $snapshot['currency'] ?? 'PHP';
        $symbol = Money::symbol($currency);
        $fmt = fn (float|int|string|null $value): string => Money::format($value, $symbol);

        $figures = [
            ['label' => 'Wallet balance', 'value' => $fmt($snapshot['balance']['total'])],
            ['label' => $month['label'].' income', 'value' => $fmt($month['income'])],
            ['label' => $month['label'].' expenses', 'value' => $fmt($month['expense'])],
            ['label' => 'Net this month', 'value' => $fmt($month['net'])],
        ];

        $actions = [];
        $risks = [];

        // Affordability.
        if ($has(['afford', 'buy', 'purchase', 'worth']) && preg_match('/(?:₱|php|p)?\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i', $question, $match)) {
            $amount = (float) str_replace(',', '', $match[1]);
            if ($amount > 0) {
                $amountCents = Money::toCents($amount);
                $afterNow = $snapshot['balance']['total_cents'] - $amountCents;
                $after30 = Money::toCents($forecast['projected_balance']) - $amountCents;
                $affordable = $afterNow >= 0 && $after30 >= 0;
                $answer = $affordable
                    ? 'Yes, you can likely afford a '.$fmt($amount).' purchase based on your recorded balance, but plan for your upcoming bills first.'
                    : 'This '.$fmt($amount).' purchase may not fit your current finances without extra funds or cutting other spending.';
                $explanation = 'Your total wallet balance is '.$fmt($snapshot['balance']['total']).'. After this purchase, the balance would be '.$fmt(Money::fromCents($afterNow)).'. Your 30-day projected balance after the purchase would be about '.$fmt(Money::fromCents($after30)).'. Lowest projected balance in the next 30 days: '.$fmt($forecast['lowest_balance']).'.';
                if ($forecast['negative_balance_dates'] !== []) {
                    $risks[] = 'Your forecast shows a possible negative balance on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j').'.';
                }
                if (($payday['has_schedule'] ?? false) && $payday['safe_to_spend_per_day'] !== null) {
                    $explanation .= ' Your safe-to-spend allowance until payday is about '.$fmt($payday['safe_to_spend_per_day']).' per day.';
                }
                $actions[] = 'Review upcoming bills before buying.';
                $actions[] = 'Run the purchase in the What-If Simulator to compare options.';

                return $this->replyPayload($answer, $explanation, [
                    ['label' => 'Purchase', 'value' => $fmt($amount)],
                    ['label' => 'Balance today', 'value' => $fmt($snapshot['balance']['total'])],
                    ['label' => 'Balance after purchase', 'value' => $fmt(Money::fromCents($afterNow))],
                    ['label' => 'Projected balance in 30 days', 'value' => $fmt(Money::fromCents($after30))],
                ], $actions, $risks);
            }
        }

        // What-if / simulation questions.
        if ($has(['what if', 'what happens if', 'simulate'])) {
            $inputs = ['months' => 12];
            $number = null;
            if (preg_match('/(?:₱|php|p)?\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i', $question, $match)) {
                $number = (float) str_replace(',', '', $match[1]);
            }
            if ($has(['save', 'saving'])) {
                if ($number !== null && $number > 0) {
                    $inputs['monthly_savings'] = $number;
                }
            }
            if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*%/i', $question, $pctMatch)) {
                $percent = (float) $pctMatch[1];
                if ($has(['salary', 'income', 'earn'])) {
                    $inputs['income_change_percent'] = $percent;
                } else {
                    $inputs['expense_change_percent'] = $percent;
                }
            }
            if ($has(['buy', 'purchase', 'laptop', 'phone']) && $number !== null) {
                $inputs['one_time_purchase'] = $number;
            }

            if (count($inputs) > 1) {
                $simulation = $this->simulations->simulate($user, $inputs);
                $summary = $simulation['summary'];
                $direction = $summary['difference'] >= 0 ? 'higher' : 'lower';
                $answer = 'Over '.$summary['total_months'].' months, that scenario ends with '.$fmt($summary['scenario_final_balance']).', which is '.$fmt(abs($summary['difference'])).' '.$direction.' than your baseline projection of '.$fmt($summary['baseline_final_balance']).'.';
                $explanation = 'This is a hypothetical simulation using '.$fmt($summary['monthly_income']).' monthly income and '.$fmt($summary['monthly_expenses']).' monthly expenses. It assumes the same change repeats every month.';
                if ($summary['negative_months'] > 0) {
                    $risks[] = 'The scenario drops below '.$fmt(0).' in '.$summary['negative_months'].' month(s).';
                }
                $actions[] = 'Open the simulator page to adjust the assumptions.';

                return $this->replyPayload($answer, $explanation, [
                    ['label' => 'Starting balance', 'value' => $fmt($summary['starting_balance'])],
                    ['label' => 'Baseline after '.$summary['total_months'].' months', 'value' => $fmt($summary['baseline_final_balance'])],
                    ['label' => 'Scenario after '.$summary['total_months'].' months', 'value' => $fmt($summary['scenario_final_balance'])],
                    ['label' => 'Difference', 'value' => $fmt($summary['difference'])],
                    ['label' => 'Lowest balance', 'value' => $fmt($summary['lowest_balance'])],
                ], $actions, $risks);
            }
        }

        // Payday safe-to-spend.
        if ($has(['payday', 'safe to spend', 'safely spend', 'until payday', 'before my next payday', 'next payday'])) {
            if (! ($payday['has_schedule'] ?? false)) {
                $answer = 'You do not have a payday schedule yet, so I cannot calculate a reliable safe-to-spend allowance until your next payday.';
                $explanation = 'Your available converted wallet balance is '.$fmt($snapshot['balance']['total']).'. Set your payday dates and expected income on the Payday page, and I will reserve upcoming bills and required savings automatically.';
                $actions[] = 'Add your payday schedule on the Payday page.';

                return $this->replyPayload($answer, $explanation, $figures, $actions, $risks);
            }

            $daysUntil = (int) $payday['days_until'];
            $nextPayday = Carbon::parse($payday['next_payday'])->format('M j, Y');
            $answer = $daysUntil > 0
                ? 'You can safely spend about '.$fmt($payday['safe_to_spend_per_day']).' per day until your next payday on '.$nextPayday.' ('.$daysUntil.' day'.($daysUntil === 1 ? '' : 's').' away).'
                : 'Your next payday is today, '.$nextPayday.'. You can safely spend about '.$fmt($payday['safe_to_spend_per_day']).' today after reserving today\'s bills and savings.';
            $explanation = 'Available balance: '.$fmt($payday['available_balance']).'. Bills due before payday: '.$fmt($payday['obligations_total']).'. Required savings reserve: '.$fmt($payday['required_savings_before_payday']).'. Preferred cash buffer: '.$fmt($payday['buffer']).'. Total safe-to-spend: '.$fmt($payday['safe_to_spend_total']).'. Expected income on payday: '.$fmt($payday['expected_income']).'. Projected balance after payday: '.$fmt($payday['projected_balance_after_payday']).'.';
            foreach ($payday['warnings'] ?? [] as $warning) {
                $risks[] = $warning;
            }
            $actions[] = 'Open the Payday breakdown to review upcoming bills.';
            $actions[] = 'Adjust your payday schedule if your pay date changed.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Safe to spend / day', 'value' => $fmt($payday['safe_to_spend_per_day'])],
                ['label' => 'Safe to spend total', 'value' => $fmt($payday['safe_to_spend_total'])],
                ['label' => 'Next payday', 'value' => $nextPayday],
                ['label' => 'Expected income', 'value' => $fmt($payday['expected_income'])],
                ['label' => 'Bills before payday', 'value' => $fmt($payday['obligations_total'])],
                ['label' => 'Projected after payday', 'value' => $fmt($payday['projected_balance_after_payday'])],
            ], $actions, $risks);
        }

        // Top spending category.
        if ($has(['where does most', 'most of my money', 'biggest category', 'most money go', 'where is my money going', 'spending go'])) {
            $categories = $snapshot['categories']['current'];
            if ($categories === []) {
                return $this->replyPayload(
                    'You have no recorded expenses in '.$month['label'].' yet.',
                    'Add your expenses so I can show where your money goes.',
                    $figures,
                    ['Record your recent expenses.'],
                    []
                );
            }
            $top = $categories[0];
            $topThree = array_slice(array_map(fn ($cat) => $cat['category'].' ('.$fmt($cat['amount']).', '.number_format($cat['percentage'], 1).'%)', $categories), 0, 3);
            $answer = 'Most of your spending in '.$month['label'].' is in '.$top['category'].': '.$fmt($top['amount']).' ('.number_format($top['percentage'], 1).'% of recorded expenses).';
            $explanation = 'Top categories: '.implode(', ', $topThree).'. Total recorded expenses this month are '.$fmt($month['actual_expense']).' across '.$month['label'].'.';
            $actions[] = 'Open Analytics to compare categories.';
            $actions[] = 'Ask the simulator what happens if you reduce this category.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Top category', 'value' => $top['category']],
                ['label' => 'Amount', 'value' => $fmt($top['amount'])],
                ['label' => 'Share of spending', 'value' => number_format($top['percentage'], 1).'%'],
                ['label' => 'Recorded expenses', 'value' => $fmt($month['actual_expense'])],
            ], $actions, $risks);
        }

        // Expense reduction suggestions.
        if (($has(['reduce', 'cut', 'lower']) && $has(['expense', 'expenses', 'spending', 'spend', 'cost', 'costs']))
            || $has(['what can i cut', 'what should i cut', 'where can i cut'])) {
            $categories = $snapshot['categories']['current'];
            if ($categories === []) {
                return $this->replyPayload(
                    'You have no recorded expenses in '.$month['label'].' yet.',
                    'Add your expenses so I can identify categories to reduce.',
                    $figures,
                    ['Record your recent expenses.'],
                    []
                );
            }

            $top = $categories[0];
            $topThree = array_slice($categories, 0, 3);
            $topThreeText = implode(', ', array_map(fn ($cat) => $cat['category'].' ('.$fmt($cat['amount']).', '.number_format($cat['percentage'], 1).'%)', $topThree));
            $potential = Money::fromCents((int) round(Money::toCents($top['amount']) * 0.10));
            $answer = 'Start with '.$top['category'].': '.$fmt($top['amount']).' ('.number_format($top['percentage'], 1).'% of recorded expenses) is your largest category in '.$month['label'].'.';
            $explanation = 'Largest spending categories: '.$topThreeText.'. Reducing '.$top['category'].' by 10% would free about '.$fmt($potential).' per month.';
            $actions[] = 'Open Analytics to review '.$top['category'].' transactions.';
            $actions[] = 'Test a 10% category cut for '.$top['category'].' in the What-If Simulator.';
            if ($month['net'] < 0) {
                $risks[] = 'Spending is higher than income this month.';
            }

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Top category', 'value' => $top['category']],
                ['label' => 'Top category amount', 'value' => $fmt($top['amount'])],
                ['label' => 'Share of spending', 'value' => number_format($top['percentage'], 1).'%'],
                ['label' => 'Recorded expenses', 'value' => $fmt($month['actual_expense'])],
                ['label' => 'Potential 10% saving', 'value' => $fmt($potential)],
            ], $actions, $risks);
        }

        // Saved this month / savings rate.
        if ($has(['how much did i save', 'how much have i saved', 'save this month', 'savings rate', 'saved this month'])) {
            $answer = $month['net'] >= 0
                ? 'You saved '.$fmt($month['net']).' of recorded income in '.$month['label'].'.'
                : 'Your recorded spending exceeded recorded income by '.$fmt(abs($month['net'])).' in '.$month['label'].'.';
            $explanation = 'Recorded income is '.$fmt($month['actual_income']).' and recorded expenses are '.$fmt($month['actual_expense']).'. '
                .($month['savings_rate'] !== null ? 'That is a savings rate of '.number_format($month['savings_rate'], 1).'%. ' : 'Add income to calculate a savings rate. ')
                .'Scheduled recurring income still due this month is '.$fmt($month['scheduled_income_remaining']).' and scheduled bills still due are '.$fmt($month['scheduled_expense_remaining']).'.';
            if ($month['net'] < 0) {
                $risks[] = 'Spending is higher than income this month.';
            }
            $actions[] = 'Ask where most of your money goes.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'].' saved', 'value' => $fmt($month['net'])],
                ['label' => 'Recorded income', 'value' => $fmt($month['actual_income'])],
                ['label' => 'Recorded expenses', 'value' => $fmt($month['actual_expense'])],
                ['label' => 'Savings rate', 'value' => $month['savings_rate'] !== null ? number_format($month['savings_rate'], 1).'%' : '—'],
            ], $actions, $risks);
        }

        // Spending more than earning.
        if ($has(['spending more than i earn', 'spend more than i earn', 'spending more than income', 'more than i earn'])) {
            $net = $month['net'];
            $answer = $net >= 0
                ? 'No. In '.$month['label'].' you recorded '.$fmt($month['actual_income']).' of income and '.$fmt($month['actual_expense']).' of expenses, leaving '.$fmt($net).'.'
                : 'Yes. In '.$month['label'].' you recorded '.$fmt($month['actual_expense']).' of expenses against '.$fmt($month['actual_income']).' of income, a shortfall of '.$fmt(abs($net)).'.';
            $explanation = $month['savings_rate'] !== null ? 'Your savings rate is '.number_format($month['savings_rate'], 1).'% this month.' : 'No income is recorded this month.';
            if ($net < 0) {
                $actions[] = 'Review your largest expense categories.';
                $risks[] = 'Continued shortfalls reduce your balance.';
            }

            return $this->replyPayload($answer, $explanation, $figures, $actions, $risks);
        }

        // Why did expenses increase / comparison.
        if ($has(['why', 'increase', 'increased', 'higher than last month', 'compared to last month', 'last month'])) {
            $prev = $snapshot['previous_month'];
            $currentActual = Money::toCents($month['actual_expense']);
            $previousActual = Money::toCents($prev['actual_expense']);
            $diff = $currentActual - $previousActual;
            if ($currentActual === 0 && $previousActual === 0) {
                return $this->replyPayload(
                    'There are no recorded expenses in '.$month['label'].' or '.$prev['label'].'.',
                    'Record expenses across at least two months to compare spending behavior.',
                    $figures,
                    ['Record this month\'s expenses.'],
                    []
                );
            }
            $increases = array_values(array_filter($snapshot['categories']['changes'], fn ($row) => $row['change'] > 0));
            usort($increases, fn ($a, $b) => Money::toCents($b['change']) <=> Money::toCents($a['change']));
            $drivers = array_slice($increases, 0, 3);
            $driverText = $drivers === []
                ? 'No category increased compared with '.$prev['label'].'.'
                : 'Largest increases: '.implode(', ', array_map(fn ($row) => $row['category'].' +'.$fmt($row['change']).($row['change_percent'] !== null ? ' ('.number_format($row['change_percent'], 1).'%)' : ''), $drivers)).'.';
            $answer = $diff > 0
                ? 'Your recorded expenses are '.$fmt(Money::fromCents(abs($diff))).' higher in '.$month['label'].' than in '.$prev['label'].'.'
                : ($diff < 0
                    ? 'Your recorded expenses are '.$fmt(Money::fromCents(abs($diff))).' lower in '.$month['label'].' than in '.$prev['label'].'.'
                    : 'Your recorded expenses are the same in '.$month['label'].' and '.$prev['label'].'.');
            $explanation = 'Recorded expenses: '.$fmt($month['actual_expense']).' in '.$month['label'].' vs '.$fmt($prev['actual_expense']).' in '.$prev['label'].'. '.$driverText;

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'], 'value' => $fmt($month['actual_expense'])],
                ['label' => $prev['label'], 'value' => $fmt($prev['actual_expense'])],
                ['label' => 'Difference', 'value' => $fmt(Money::fromCents($diff))],
            ], ['Open Analytics for the full category breakdown.'], $risks);
        }

        // Budget.
        if ($has(['budget', 'left to spend'])) {
            $budget = $snapshot['budget'];
            $daysLeft = max(1, $asOf->daysInMonth - $asOf->day + 1);
            if ($budget === null) {
                $answer = 'You do not have a monthly budget set yet, so there is no budget limit to compare against.';
                $perDay = $forecast['has_sufficient_data'] ? ' Your 30-day projected balance is '.$fmt($forecast['projected_balance']).'.' : '';
                $explanation = 'Your wallet balance is '.$fmt($snapshot['balance']['total']).' and recorded expenses this month are '.$fmt($month['actual_expense']).'.'.$perDay;
                $actions[] = 'Set a monthly budget on the dashboard.';
                if ($forecast['negative_balance_dates'] !== []) {
                    $risks[] = 'Projected negative balance on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j').'.';
                }

                return $this->replyPayload($answer, $explanation, $figures, $actions, $risks);
            }
            $remaining = $budget['remaining'];
            $safe = $remaining > 0 ? $remaining / $daysLeft : 0.0;
            $answer = $remaining >= 0
                ? 'You can spend about '.$fmt($safe).' per day for the remaining '.$daysLeft.' day'.($daysLeft === 1 ? '' : 's').' of '.$month['label'].' within your budget.'
                : 'Your recorded spending is over your monthly budget by '.$fmt(abs($remaining)).'.';
            $explanation = 'Budget limit: '.$fmt($budget['monthly_limit']).'. Recorded spending: '.$fmt($budget['spent']).' ('.number_format($budget['used_percent'], 1).'%). Left in budget: '.$fmt($remaining).'.';
            if ($remaining < 0) {
                $risks[] = 'You are over budget this month.';
                $actions[] = 'Review the largest spending categories.';
            }

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Left in budget', 'value' => $fmt($remaining)],
                ['label' => 'Budget / day', 'value' => $fmt($safe)],
                ['label' => 'Days left', 'value' => (string) $daysLeft],
                ['label' => 'Budget used', 'value' => number_format($budget['used_percent'], 1).'%'],
            ], $actions, $risks);
        }

        // Goals.
        if ($has(['goal', 'goals', 'how long', 'reach my savings'])) {
            if ($snapshot['goals'] === []) {
                return $this->replyPayload(
                    'You have no savings goals set yet.',
                    'Create a goal on the dashboard to see progress and estimated completion dates.',
                    $figures,
                    ['Add a financial goal on the dashboard.'],
                    []
                );
            }
            $lines = [];
            $goalFigures = [];
            foreach ($snapshot['goals'] as $goal) {
                $line = $goal['name'].': '.$fmt($goal['current_amount']).' of '.$fmt($goal['target_amount']).' ('.number_format($goal['progress_percent'], 1).'%)';
                if ($goal['projected_completion']) {
                    $line .= ', projected completion '.Carbon::parse($goal['projected_completion'])->format('M j, Y');
                } elseif ($goal['remaining'] > 0) {
                    $line .= ', no positive projected monthly net to project from yet';
                }
                if ($goal['required_monthly'] !== null) {
                    $line .= ', needs '.$fmt($goal['required_monthly']).'/month to meet the deadline';
                }
                $lines[] = $line;
                $goalFigures[] = ['label' => $goal['name'], 'value' => number_format($goal['progress_percent'], 1).'%'];
            }
            $answer = 'You have '.count($snapshot['goals']).' savings goal'.(count($snapshot['goals']) === 1 ? '' : 's').'. '.$lines[0];
            $explanation = implode(' ', $lines).' Projections use your projected monthly net of '.$fmt($month['projected_net']).' (recorded plus scheduled remaining).';

            return $this->replyPayload($answer, $explanation, array_slice($goalFigures, 0, 5), ['Open the simulator to test a higher monthly saving.'], $risks);
        }

        // Forecast / future balance.
        if ($has(['forecast', 'next week', 'next month', 'next 30', 'next 7', 'future', 'cash flow', 'projected', '60 days', '90 days'])) {
            $answer = $forecast['negative_balance_dates'] !== []
                ? 'Your balance may go negative on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j, Y').' if nothing changes.'
                : 'Your balance is projected to be '.$fmt($forecast['projected_balance']).' in '.$forecast['days'].' days.';
            $explanation = 'Starting balance: '.$fmt($forecast['starting_balance']).'. Expected income: '.$fmt($forecast['expected_income']).'. Expected expenses: '.$fmt($forecast['expected_expenses']).' (fixed '.$fmt($forecast['fixed_expenses']).', variable '.$fmt($forecast['variable_expenses']).'). Lowest projected balance: '.$fmt($forecast['lowest_balance']).' on '.Carbon::parse($forecast['lowest_balance_date'])->format('M j').'. Confidence: '.$forecast['confidence_label'].'. '.implode(' ', $forecast['assumptions']);
            if (! $forecast['has_sufficient_data']) {
                $risks[] = 'Limited spending history; projections may change.';
            }
            if ($forecast['negative_balance_dates'] !== []) {
                $risks[] = 'A negative balance is projected within '.$forecast['days'].' days.';
                $actions[] = 'Reduce upcoming discretionary spending or add income.';
            }

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Projected balance ('.$forecast['days'].'d)', 'value' => $fmt($forecast['projected_balance'])],
                ['label' => 'Expected income', 'value' => $fmt($forecast['expected_income'])],
                ['label' => 'Expected expenses', 'value' => $fmt($forecast['expected_expenses'])],
                ['label' => 'Lowest projected', 'value' => $fmt($forecast['lowest_balance'])],
            ], $actions, $risks);
        }

        // Bills / recurring.
        if ($has(['bill', 'bills', 'due', 'recurring', 'subscription', 'subscriptions', 'rent'])) {
            $bills = array_values(array_filter($snapshot['recurring'], fn ($row) => $row['type'] === 'expense'));
            if ($bills === []) {
                return $this->replyPayload(
                    'You have no active recurring bills recorded.',
                    'Add recurring bills so forecasts can include them on their due dates.',
                    $figures,
                    ['Add a bill from the Bills page.'],
                    []
                );
            }
            $next = $forecast['upcoming_obligations'][0] ?? null;
            $answer = 'Your active recurring bills total '.$fmt($snapshot['recurring_expense_monthly']).' per month across '.count($bills).' item'.(count($bills) === 1 ? '' : 's').'.';
            $explanation = 'Bills: '.implode(', ', array_map(fn ($bill) => $bill['name'].' ('.$fmt($bill['amount']).' '.$bill['frequency'].')', array_slice($bills, 0, 8))).'.'
                .($next ? ' Next due: '.$next['name'].' on '.Carbon::parse($next['date'])->format('M j').' for '.$fmt($next['amount']).'.' : '');
            $actions[] = 'Review recurring bills on the Bills page.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Recurring bills / month', 'value' => $fmt($snapshot['recurring_expense_monthly'])],
                ['label' => 'Active bills', 'value' => (string) count($bills)],
                ['label' => 'Next due', 'value' => $next ? $next['name'].' · '.Carbon::parse($next['date'])->format('M j') : 'None in 30 days'],
            ], $actions, $risks);
        }

        // Debt.
        if ($has(['debt', 'debts', 'loan', 'loans', 'interest', 'credit card', 'pay off'])) {
            $comparison = $this->debts->compare($user);
            if (! $comparison['has_debts']) {
                return $this->replyPayload(
                    'You have no recorded debts or liabilities.',
                    'Add liabilities with balances and interest rates to compare payoff strategies.',
                    $figures,
                    ['Add liabilities from the Assets page.'],
                    []
                );
            }
            $totalDebt = array_sum(array_map(fn ($debt) => Money::toCents($debt['balance']), $comparison['debts']));
            $answer = $comparison['recommendation'] === 'avalanche'
                ? 'Avalanche (highest interest first) saves the most interest: about '.$fmt($comparison['estimated_interest_saved']).' less than snowball.'
                : 'Both strategies cost about the same interest with your current rates.';
            $explanation = 'Total recorded debt: '.$fmt(Money::fromCents($totalDebt)).'. Snowball: '.$comparison['snowball']['duration_label'].', interest '.$fmt($comparison['snowball']['total_interest']).'. Avalanche: '.$comparison['avalanche']['duration_label'].', interest '.$fmt($comparison['avalanche']['total_interest']).'.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Total debt', 'value' => $fmt(Money::fromCents($totalDebt))],
                ['label' => 'Snowball interest', 'value' => $fmt($comparison['snowball']['total_interest'])],
                ['label' => 'Avalanche interest', 'value' => $fmt($comparison['avalanche']['total_interest'])],
            ], ['Open Forecast to see the debt payoff comparison.'], $risks);
        }

        // Income.
        if ($has(['income', 'salary', 'earn', 'earning', 'earned', 'paycheck'])) {
            $answer = 'Your recorded income in '.$month['label'].' is '.$fmt($month['actual_income']).'.';
            $explanation = 'Recorded income this month: '.$fmt($month['actual_income']).'. Scheduled recurring income still due this month: '.$fmt($month['scheduled_income_remaining']).'. Active recurring income: '.$fmt($month['recurring_income']).' per month. Year-to-date income: '.$fmt($snapshot['ytd']['income']).'.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'].' income', 'value' => $fmt($month['actual_income'])],
                ['label' => 'Recurring income / month', 'value' => $fmt($month['recurring_income'])],
                ['label' => 'YTD income', 'value' => $fmt($snapshot['ytd']['income'])],
            ], $actions, $risks);
        }

        // Default overview.
        $topInsight = null;
        if ($snapshot['categories']['current'] !== []) {
            $top = $snapshot['categories']['current'][0];
            $topInsight = 'Your largest spending category is '.$top['category'].' ('.$fmt($top['amount']).').';
        }
        $answer = 'Here is your financial overview for '.$month['label'].': balance '.$fmt($snapshot['balance']['total']).', recorded income '.$fmt($month['actual_income']).', recorded expenses '.$fmt($month['actual_expense']).', net '.$fmt($month['net']).'.';
        $explanation = trim(($topInsight ?? 'No expenses recorded yet this month.').' Your 30-day projected balance is '.$fmt($forecast['projected_balance']).' (estimate). Ask me about spending, budgets, savings, goals, bills, forecasts, or what-if scenarios.');
        $actions[] = 'Ask where most of your money goes.';
        $actions[] = 'Ask if you can afford a purchase.';
        if ($forecast['negative_balance_dates'] !== []) {
            $risks[] = 'A negative balance is projected on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j').'.';
        }

        return $this->replyPayload($answer, $explanation, $figures, $actions, $risks);
    }

    /**
     * @param  array<int, array{label:string,value:string}>  $figures
     * @param  array<int, string>  $actions
     * @param  array<int, string>  $risks
     * @return array<string, mixed>
     */
    private function replyPayload(string $answer, string $explanation, array $figures, array $actions, array $risks): array
    {
        return [
            'answer' => $answer,
            'explanation' => $explanation,
            'figures' => array_slice($figures, 0, 6),
            'actions' => array_values($actions),
            'risks' => array_values($risks),
            'suggested_questions' => array_slice($this->suggestedQuestions(), 0, 4),
        ];
    }
}
