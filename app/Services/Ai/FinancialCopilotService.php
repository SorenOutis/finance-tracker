<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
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
    ) {}

    public function isAiConfigured(): bool
    {
        return filled(config('services.ai.key'));
    }

    /**
     * @return array<int, string>
     */
    public function suggestedQuestions(): array
    {
        return [
            'Where does most of my money go?',
            'How much money did I save this month?',
            'Can I afford a ₱15,000 purchase?',
            'How much can I safely spend until my next payday?',
            'What expenses should I reduce?',
            'Am I spending more than I earn?',
            'How long will it take me to reach my savings goal?',
            'What happens if I save ₱2,000 monthly?',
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
        $source = 'offline';
        $reply = null;

        if ($this->isAiConfigured()) {
            try {
                $reply = $this->askProvider($conversation, $question, $retrieval['context'], $retrieval['used']);
                $source = 'ai';
            } catch (Throwable $exception) {
                Log::warning('AI copilot provider unavailable; using local calculations.', [
                    'error' => $exception->getMessage(),
                ]);
                $reply = null;
            }
        }

        if ($reply === null) {
            $reply = $this->offlineReply($user, $question, $retrieval['snapshot'], $retrieval['forecast']);
        }

        $reply['source'] = $source;
        $reply['ai_enabled'] = $this->isAiConfigured();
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
     * @param  array<int, string>  $used
     * @return array<string, mixed>
     */
    private function askProvider(AiConversation $conversation, string $question, array $context, array $used): array
    {
        $config = config('services.ai');
        $endpoint = rtrim((string) ($config['endpoint'] ?? ''), '/');
        if ($endpoint === '') {
            throw new RuntimeException('AI endpoint is not configured.');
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

        // Replace the last user message with a version that includes the verified context.
        $lastIndex = count($history) - 1;
        if ($lastIndex >= 0 && $history[$lastIndex]['role'] === 'user') {
            $history[$lastIndex]['content'] = "Verified financial context (JSON, all amounts in PHP):\n"
                .json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                ."\n\nUser question: ".$question;
        }

        $system = 'You are the AI Financial Copilot inside a personal finance app. '
            .'Use ONLY the verified financial context provided. Never invent transactions, balances, rates, or forecasts. '
            .'If the context is insufficient, say so clearly. Currency is Philippine Peso (₱). '
            .'You cannot move money or change records; only explain and suggest. '
            .'Do not promise guaranteed returns. Keep it concise and practical. '
            .'Reply as strict JSON with keys: answer (short direct answer string), explanation (string), '
            .'figures (array of {label, value} using values from the context), actions (array of short strings), '
            .'risks (array of short strings), suggested_questions (array of 2-3 short follow-up questions).';

        $response = Http::withToken((string) $config['key'])
            ->acceptJson()
            ->timeout((int) ($config['timeout'] ?? 20))
            ->post($endpoint, [
                'model' => $config['model'] ?? 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ...$history,
                ],
                'max_tokens' => (int) ($config['max_tokens'] ?? 900),
                'temperature' => 0.2,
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
     * Deterministic answers calculated from verified records when AI is off or unreachable.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $forecast
     * @return array<string, mixed>
     */
    private function offlineReply(User $user, string $question, array $snapshot, array $forecast): array
    {
        $q = strtolower($question);
        $has = fn (array $keywords) => collect($keywords)->contains(fn ($keyword) => str_contains($q, $keyword));
        $asOf = Carbon::parse($snapshot['as_of']);
        $month = $snapshot['month'];
        $figures = [
            ['label' => 'Wallet balance', 'value' => Money::format($snapshot['balance']['total'])],
            ['label' => $month['label'].' income', 'value' => Money::format($month['income'])],
            ['label' => $month['label'].' expenses', 'value' => Money::format($month['expense'])],
            ['label' => 'Net this month', 'value' => Money::format($month['net'])],
        ];

        $actions = [];
        $risks = [];

        // Affordability.
        if ($has(['afford', 'buy', 'purchase', 'worth']) && preg_match('/(?:₱|php|p)?\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i', $question, $match)) {
            $amount = (float) str_replace(',', '', $match[1]);
            if ($amount > 0) {
                $amountCents = Money::toCents($amount);
                $afterNow = $snapshot['balance']['total_cents'] - $amountCents;
                $after30 = (int) round($forecast['projected_balance'] * 100) - $amountCents;
                $affordable = $afterNow >= 0 && $after30 >= 0;
                $answer = $affordable
                    ? 'Yes, you can likely afford a '.Money::format($amount).' purchase based on your recorded balance, but plan for your upcoming bills first.'
                    : 'This '.Money::format($amount).' purchase may not fit your current finances without extra funds or cutting other spending.';
                $explanation = 'Your total wallet balance is '.Money::format($snapshot['balance']['total']).'. After this purchase, the balance would be '.Money::format(Money::fromCents($afterNow)).'. Your 30-day projected balance after the purchase would be about '.Money::format(Money::fromCents($after30)).'. Lowest projected balance in the next 30 days: '.Money::format($forecast['lowest_balance']).'.';
                if ($forecast['negative_balance_dates'] !== []) {
                    $risks[] = 'Your forecast shows a possible negative balance on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j').'.';
                }
                $actions[] = 'Review upcoming bills before buying.';
                $actions[] = 'Run the purchase in the What-If Simulator to compare options.';

                return $this->replyPayload($answer, $explanation, [
                    ['label' => 'Purchase', 'value' => Money::format($amount)],
                    ['label' => 'Balance today', 'value' => Money::format($snapshot['balance']['total'])],
                    ['label' => 'Balance after purchase', 'value' => Money::format(Money::fromCents($afterNow))],
                    ['label' => 'Projected balance in 30 days', 'value' => Money::format(Money::fromCents($after30))],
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
                $answer = 'Over '.$summary['total_months'].' months, that scenario ends with '.Money::format($summary['scenario_final_balance']).', which is '.Money::format(abs($summary['difference'])).' '.$direction.' than your baseline projection of '.Money::format($summary['baseline_final_balance']).'.';
                $explanation = 'This is a hypothetical simulation using '.Money::format($summary['monthly_income']).' monthly income and '.Money::format($summary['monthly_expenses']).' monthly expenses. It assumes the same change repeats every month.';
                if ($summary['negative_months'] > 0) {
                    $risks[] = 'The scenario drops below ₱0 in '.$summary['negative_months'].' month(s).';
                }
                $actions[] = 'Open the simulated page to adjust the assumptions.';

                return $this->replyPayload($answer, $explanation, [
                    ['label' => 'Starting balance', 'value' => Money::format($summary['starting_balance'])],
                    ['label' => 'Baseline after '.$summary['total_months'].' months', 'value' => Money::format($summary['baseline_final_balance'])],
                    ['label' => 'Scenario after '.$summary['total_months'].' months', 'value' => Money::format($summary['scenario_final_balance'])],
                    ['label' => 'Difference', 'value' => Money::format($summary['difference'])],
                    ['label' => 'Lowest balance', 'value' => Money::format($summary['lowest_balance'])],
                ], $actions, $risks);
            }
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
            $topThree = array_slice(array_map(fn ($cat) => $cat['category'].' ('.Money::format($cat['amount']).', '.number_format($cat['percentage'], 1).'%)', $categories), 0, 3);
            $answer = 'Most of your spending in '.$month['label'].' is in '.$top['category'].': '.Money::format($top['amount']).' ('.number_format($top['percentage'], 1).'% of recorded expenses).';
            $explanation = 'Top categories: '.implode(', ', $topThree).'. Total recorded expenses this month are '.Money::format($month['actual_expense']).'.';
            $actions[] = 'Open Analytics to compare categories.';
            $actions[] = 'Ask the simulator what happens if you reduce this category.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Top category', 'value' => $top['category']],
                ['label' => 'Amount', 'value' => Money::format($top['amount'])],
                ['label' => 'Share of spending', 'value' => number_format($top['percentage'], 1).'%'],
                ['label' => 'Recorded expenses', 'value' => Money::format($month['actual_expense'])],
            ], $actions, $risks);
        }

        // Saved this month / savings rate.
        if ($has(['how much did i save', 'how much have i saved', 'save this month', 'savings rate', 'saved this month'])) {
            $answer = $month['net'] >= 0
                ? 'You saved '.Money::format($month['net']).' in '.$month['label'].'.'
                : 'Your spending exceeded your income by '.Money::format(abs($month['net'])).' in '.$month['label'].'.';
            $explanation = 'Income is '.Money::format($month['income']).' and expenses are '.Money::format($month['expense']).', including your active recurring items. '.
                ($month['savings_rate'] !== null ? 'That is a savings rate of '.number_format($month['savings_rate'], 1).'%.' : 'Add income to calculate a savings rate.');
            if ($month['net'] < 0) {
                $risks[] = 'Spending is higher than income this month.';
            }
            $actions[] = 'Ask where most of your money goes.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'].' saved', 'value' => Money::format($month['net'])],
                ['label' => 'Income', 'value' => Money::format($month['income'])],
                ['label' => 'Expenses', 'value' => Money::format($month['expense'])],
                ['label' => 'Savings rate', 'value' => $month['savings_rate'] !== null ? number_format($month['savings_rate'], 1).'%' : '—'],
            ], $actions, $risks);
        }

        // Spending more than earning.
        if ($has(['spending more than i earn', 'spend more than i earn', 'spending more than income', 'more than i earn'])) {
            $net = $month['net'];
            $answer = $net >= 0
                ? 'No. In '.$month['label'].' you earned '.Money::format($month['income']).' and spent '.Money::format($month['expense']).', leaving '.Money::format($net).'.'
                : 'Yes. In '.$month['label'].' you spent '.Money::format($month['expense']).' against '.Money::format($month['income']).' of income, a shortfall of '.Money::format(abs($net)).'.';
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
                : 'Largest increases: '.implode(', ', array_map(fn ($row) => $row['category'].' +'.Money::format($row['change']).($row['change_percent'] !== null ? ' ('.number_format($row['change_percent'], 1).'%)' : ''), $drivers)).'.';
            $answer = $diff > 0
                ? 'Your recorded expenses are '.Money::format(Money::fromCents(abs($diff))).' higher in '.$month['label'].' than in '.$prev['label'].'.'
                : ($diff < 0
                    ? 'Your recorded expenses are '.Money::format(Money::fromCents(abs($diff))).' lower in '.$month['label'].' than in '.$prev['label'].'.'
                    : 'Your recorded expenses are the same in '.$month['label'].' and '.$prev['label'].'.');
            $explanation = 'Recorded expenses: '.Money::format($month['actual_expense']).' in '.$month['label'].' vs '.Money::format($prev['actual_expense']).' in '.$prev['label'].'. '.$driverText;

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'], 'value' => Money::format($month['actual_expense'])],
                ['label' => $prev['label'], 'value' => Money::format($prev['actual_expense'])],
                ['label' => 'Difference', 'value' => Money::format(Money::fromCents($diff))],
            ], ['Open Analytics for the full category breakdown.'], $risks);
        }

        // Budget / safe to spend.
        if ($has(['budget', 'safe to spend', 'left to spend', 'until payday', 'payday'])) {
            $budget = $snapshot['budget'];
            $daysLeft = max(1, $asOf->daysInMonth - $asOf->day + 1);
            if ($budget === null) {
                $answer = 'You do not have a monthly budget set yet, so there is no budget limit to compare against.';
                $perDay = $forecast['has_sufficient_data'] ? ' Your 30-day projected balance is '.Money::format($forecast['projected_balance']).'.' : '';
                $explanation = 'Your wallet balance is '.Money::format($snapshot['balance']['total']).' and recorded expenses this month are '.Money::format($month['actual_expense']).'.'.$perDay;
                $actions[] = 'Set a monthly budget on the dashboard.';
                if ($forecast['negative_balance_dates'] !== []) {
                    $risks[] = 'Projected negative balance on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j').'.';
                }

                return $this->replyPayload($answer, $explanation, $figures, $actions, $risks);
            }
            $remaining = $budget['remaining'];
            $safe = $remaining > 0 ? $remaining / $daysLeft : 0.0;
            $answer = $remaining >= 0
                ? 'You can safely spend about '.Money::format($safe).' per day for the remaining '.$daysLeft.' day'.($daysLeft === 1 ? '' : 's').' of '.$month['label'].'.'
                : 'Your spending is over your monthly budget by '.Money::format(abs($remaining)).'.';
            $explanation = 'Budget limit: '.Money::format($budget['monthly_limit']).'. Spent so far: '.Money::format($budget['spent']).' ('.number_format($budget['used_percent'], 1).'%). Left to spend: '.Money::format($remaining).'.';
            if ($remaining < 0) {
                $risks[] = 'You are over budget this month.';
                $actions[] = 'Review the largest spending categories.';
            }

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Left to spend', 'value' => Money::format($remaining)],
                ['label' => 'Safe to spend / day', 'value' => Money::format($safe)],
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
                $line = $goal['name'].': '.Money::format($goal['current_amount']).' of '.Money::format($goal['target_amount']).' ('.number_format($goal['progress_percent'], 1).'%)';
                if ($goal['projected_completion']) {
                    $line .= ', projected completion '.Carbon::parse($goal['projected_completion'])->format('M j, Y');
                } elseif ($goal['remaining'] > 0) {
                    $line .= ', no positive monthly net to project from yet';
                }
                if ($goal['required_monthly'] !== null) {
                    $line .= ', needs '.Money::format($goal['required_monthly']).'/month to meet the deadline';
                }
                $lines[] = $line;
                $goalFigures[] = ['label' => $goal['name'], 'value' => number_format($goal['progress_percent'], 1).'%'];
            }
            $answer = 'You have '.count($snapshot['goals']).' savings goal'.(count($snapshot['goals']) === 1 ? '' : 's').'. '.$lines[0];
            $explanation = implode(' ', $lines).' Projections assume your current monthly net of '.Money::format($month['net']).' continues.';

            return $this->replyPayload($answer, $explanation, array_slice($goalFigures, 0, 5), ['Open the simulator to test a higher monthly saving.'], $risks);
        }

        // Forecast / future balance.
        if ($has(['forecast', 'next week', 'next month', 'next 30', 'next 7', 'future', 'cash flow', 'projected'])) {
            $answer = $forecast['negative_balance_dates'] !== []
                ? 'Your balance may go negative on '.Carbon::parse($forecast['negative_balance_dates'][0])->format('M j, Y').' if nothing changes.'
                : 'Your balance is projected to be '.Money::format($forecast['projected_balance']).' in '.$forecast['days'].' days.';
            $explanation = 'Starting balance: '.Money::format($forecast['starting_balance']).'. Expected income: '.Money::format($forecast['expected_income']).'. Expected expenses: '.Money::format($forecast['expected_expenses']).'. Lowest projected balance: '.Money::format($forecast['lowest_balance']).' on '.Carbon::parse($forecast['lowest_balance_date'])->format('M j').'. '.implode(' ', $forecast['assumptions']);
            if (! $forecast['has_sufficient_data']) {
                $risks[] = 'Limited spending history; projections may change.';
            }
            if ($forecast['negative_balance_dates'] !== []) {
                $risks[] = 'A negative balance is projected within '.$forecast['days'].' days.';
                $actions[] = 'Reduce upcoming discretionary spending or add income.';
            }

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Projected balance ('.$forecast['days'].'d)', 'value' => Money::format($forecast['projected_balance'])],
                ['label' => 'Expected income', 'value' => Money::format($forecast['expected_income'])],
                ['label' => 'Expected expenses', 'value' => Money::format($forecast['expected_expenses'])],
                ['label' => 'Lowest projected', 'value' => Money::format($forecast['lowest_balance'])],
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
            $answer = 'Your active recurring bills total '.Money::format($snapshot['recurring_expense_monthly']).' per month across '.count($bills).' item'.(count($bills) === 1 ? '' : 's').'.';
            $explanation = 'Bills: '.implode(', ', array_map(fn ($bill) => $bill['name'].' ('.Money::format($bill['amount']).' '.$bill['frequency'].')', array_slice($bills, 0, 8))).'.'
                .($next ? ' Next due: '.$next['name'].' on '.Carbon::parse($next['date'])->format('M j').' for '.Money::format($next['amount']).'.' : '');
            $actions[] = 'Review recurring bills on the Bills page.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Recurring bills / month', 'value' => Money::format($snapshot['recurring_expense_monthly'])],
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
                ? 'Avalanche (highest interest first) saves the most interest: about '.Money::format($comparison['estimated_interest_saved']).' less than snowball.'
                : 'Both strategies cost about the same interest with your current rates.';
            $explanation = 'Total recorded debt: '.Money::format(Money::fromCents($totalDebt)).'. Snowball: '.$comparison['snowball']['duration_label'].', interest '.Money::format($comparison['snowball']['total_interest']).'. Avalanche: '.$comparison['avalanche']['duration_label'].', interest '.Money::format($comparison['avalanche']['total_interest']).'.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => 'Total debt', 'value' => Money::format(Money::fromCents($totalDebt))],
                ['label' => 'Snowball interest', 'value' => Money::format($comparison['snowball']['total_interest'])],
                ['label' => 'Avalanche interest', 'value' => Money::format($comparison['avalanche']['total_interest'])],
            ], ['Open Forecast to see the debt payoff comparison.'], $risks);
        }

        // Income.
        if ($has(['income', 'salary', 'earn', 'earning', 'earned', 'paycheck'])) {
            $answer = 'Your income in '.$month['label'].' is '.Money::format($month['income']).'.';
            $explanation = 'Recorded income this month: '.Money::format($month['actual_income']).'. Active recurring income: '.Money::format($month['recurring_income']).' per month. Year-to-date income: '.Money::format($snapshot['ytd']['income']).'.';

            return $this->replyPayload($answer, $explanation, [
                ['label' => $month['label'].' income', 'value' => Money::format($month['income'])],
                ['label' => 'Recurring income / month', 'value' => Money::format($month['recurring_income'])],
                ['label' => 'YTD income', 'value' => Money::format($snapshot['ytd']['income'])],
            ], $actions, $risks);
        }

        // Default overview.
        $topInsight = null;
        if ($snapshot['categories']['current'] !== []) {
            $top = $snapshot['categories']['current'][0];
            $topInsight = 'Your largest spending category is '.$top['category'].' ('.Money::format($top['amount']).').';
        }
        $answer = 'Here is your financial overview for '.$month['label'].': balance '.Money::format($snapshot['balance']['total']).', income '.Money::format($month['income']).', expenses '.Money::format($month['expense']).', net '.Money::format($month['net']).'.';
        $explanation = trim(($topInsight ?? 'No expenses recorded yet this month.').' Your 30-day projected balance is '.Money::format($forecast['projected_balance']).' (estimate). Ask me about spending, budgets, savings, goals, bills, forecasts, or what-if scenarios.');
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
