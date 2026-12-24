<?php

namespace App\Services\Ai;

/**
 * Validates a structured AI copilot reply against verified context and local
 * calculations. Every amount is tied to the financial metric named near it,
 * and currency, reporting period, and dates must match the verified data.
 */
class FinancialReplyValidator
{
    /**
     * @var array<string, string>
     */
    private const CURRENCY_SYMBOLS = [
        'A$' => 'AUD',
        'C$' => 'CAD',
        'S$' => 'SGD',
        'HK$' => 'HKD',
        'NZ$' => 'NZD',
        'CHF' => 'CHF',
        'RM' => 'MYR',
        'Rp' => 'IDR',
        '₱' => 'PHP',
        '$' => 'USD',
        '€' => 'EUR',
        '£' => 'GBP',
        '¥' => 'JPY',
        '₹' => 'INR',
        '₩' => 'KRW',
        '฿' => 'THB',
        '₫' => 'VND',
    ];

    /**
     * @var array<int, string>
     */
    private const CURRENCY_CODES = [
        'PHP', 'USD', 'EUR', 'GBP', 'JPY', 'AUD', 'CAD', 'SGD', 'AED',
        'CNY', 'INR', 'HKD', 'NZD', 'KRW', 'MYR', 'THB', 'IDR', 'VND',
        'SAR', 'CHF',
    ];

    /**
     * @var array<int, string>
     */
    private const RESPONSE_TEXT_FIELDS = [
        'answer',
        'explanation',
        'actions',
        'risks',
        'assumptions',
        'suggested_questions',
    ];

    private const MONTHS_PATTERN = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';

    /**
     * @param  array<string, mixed>  $reply
     * @param  array<string, mixed>  $retrieval
     * @param  array<string, mixed>  $localReply
     */
    public function matches(array $reply, array $retrieval, array $localReply): bool
    {
        $baseCurrency = strtoupper((string) ($retrieval['context']['currency']
            ?? $retrieval['snapshot']['currency']
            ?? 'PHP'));
        $facts = $this->buildFacts($retrieval, $localReply, $baseCurrency);

        foreach (($reply['figures'] ?? []) as $figure) {
            if (! is_array($figure)) {
                continue;
            }
            if (! $this->validateFigure(
                (string) ($figure['label'] ?? ''),
                (string) ($figure['value'] ?? ''),
                $facts,
                $baseCurrency,
            )) {
                return false;
            }
        }

        foreach (self::RESPONSE_TEXT_FIELDS as $field) {
            $items = $reply[$field] ?? [];
            if (! is_array($items)) {
                $items = [(string) $items];
            }

            foreach ($items as $item) {
                if (! is_string($item) || trim($item) === '') {
                    continue;
                }
                if (! $this->validateText($item, $facts, $baseCurrency)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $retrieval
     * @param  array<string, mixed>  $localReply
     * @return array<string, mixed>
     */
    private function buildFacts(array $retrieval, array $localReply, string $baseCurrency): array
    {
        $facts = [
            'amounts' => [],
            'numbers' => [],
            'percents' => [],
            'dates' => [],
            'allowed_dates' => [],
            'allowed_months' => [],
            'month_labels' => ['current' => [], 'previous' => []],
            'local_figures' => [],
            'aliases' => [],
            'all_aliases' => [],
            'forecast_days' => null,
        ];

        $snapshot = is_array($retrieval['snapshot'] ?? null) ? $retrieval['snapshot'] : [];
        if (isset($snapshot['month']['label'])) {
            $this->registerMonthLabel($facts, (string) $snapshot['month']['label'], 'current');
        }
        if (isset($snapshot['previous_month']['label'])) {
            $this->registerMonthLabel($facts, (string) $snapshot['previous_month']['label'], 'previous');
        }
        if (isset($snapshot['as_of'])) {
            $this->addDateString($facts, null, (string) $snapshot['as_of']);
        }

        $context = is_array($retrieval['context'] ?? null) ? $retrieval['context'] : [];
        $this->registerDynamicAliases($context, $facts);
        $facts['all_aliases'] = array_merge($this->aliasMap(), $facts['aliases']);

        $this->collectContext($context, [], $facts);
        $this->addDerivedTotals($context, $facts);

        foreach (($localReply['figures'] ?? []) as $figure) {
            if (! is_array($figure)) {
                continue;
            }
            $label = (string) ($figure['label'] ?? '');
            $value = (string) ($figure['value'] ?? '');
            $metric = $this->metricForLabel($label, $facts);
            $facts['local_figures'][$this->normaliseLabel($label)] = [
                'value' => $value,
                'metric' => $metric,
            ];
            if ($metric !== null) {
                $this->addValueToMetric($facts, $metric, $value);
            }
        }

        foreach (self::RESPONSE_TEXT_FIELDS as $field) {
            $items = $localReply[$field] ?? [];
            if (! is_array($items)) {
                $items = [(string) $items];
            }
            foreach ($items as $item) {
                if (is_string($item)) {
                    $this->indexVerifiedText($item, $facts);
                }
            }
        }

        return $facts;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $facts
     */
    private function registerDynamicAliases(array $context, array &$facts): void
    {
        $add = function (mixed $rows, string $metricPrefix) use (&$facts): void {
            if (! is_array($rows)) {
                return;
            }
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = $row['category'] ?? $row['name'] ?? null;
                if (! is_string($name) || trim($name) === '') {
                    continue;
                }
                $key = strtolower(trim($name));
                if (! isset($facts['aliases'][$key])) {
                    $facts['aliases'][$key] = $metricPrefix.':'.$key;
                }
            }
        };

        $add($context['spending']['this_month_by_category'] ?? [], 'category');
        $add($context['spending']['month_over_month_changes'] ?? [], 'category');
        $add($context['recurring']['items'] ?? [], 'recurring_item');
        $add($context['debts']['liabilities'] ?? [], 'debt_item');
        $add($context['debts']['comparison']['debts'] ?? [], 'debt_item');
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function collectContext(mixed $value, array $path, array &$facts, ?string $itemName = null): void
    {
        if (is_array($value)) {
            $name = $this->itemName($value);
            foreach ($value as $key => $child) {
                $this->collectContext($child, [...$path, (string) $key], $facts, $name ?? $itemName);
            }

            return;
        }

        if ($value === null || is_bool($value)) {
            return;
        }

        if (is_string($value)) {
            $this->handleContextString($value, $path, $facts);
        } elseif (is_int($value) || is_float($value)) {
            $this->handleContextNumber((float) $value, $path, $facts, $itemName);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemName(array $item): ?string
    {
        foreach (['category', 'name'] as $key) {
            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                return $item[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function handleContextString(string $value, array $path, array &$facts): void
    {
        $last = (string) ($path[count($path) - 1] ?? '');
        $pathString = implode('.', $path);

        $dateMetric = match (true) {
            $last === 'next_payday' => 'next_payday',
            $last === 'lowest_balance_date' => 'lowest_balance_date',
            in_array($last, ['deadline', 'projected_completion'], true) => 'goal_projection',
            in_array($last, ['date', 'next_due_date'], true) => 'date',
            default => null,
        };

        if ($dateMetric !== null) {
            $this->addDateString($facts, $dateMetric, $value);
        } else {
            $this->addDateString($facts, null, $value);
        }

        if ($last === 'month' || $last === 'label') {
            if (str_contains($pathString, 'previous_month')) {
                $this->registerMonthLabel($facts, $value, 'previous');
            } elseif (preg_match('/^[A-Za-z]+\s+\d{4}$/', trim($value))) {
                $this->registerMonthLabel($facts, $value, 'current');
            }
        }

        if (str_contains($value, '₱') || str_contains($value, '$') || preg_match('/\b(?:PHP|USD|EUR|GBP|JPY|AUD|CAD|SGD|AED|CNY|INR)\b/i', $value)) {
            foreach ($this->extractAmountClaims($value) as $claim) {
                $metric = $this->metricForClaim($value, $claim, $facts);
                if ($metric !== null) {
                    $this->addAmount($facts, $metric, $claim['value']);
                }
            }
        }

        foreach ($this->extractPercentClaims($value) as $claim) {
            $metric = $this->metricForClaim($value, $claim, $facts);
            if ($metric !== null) {
                $this->addPercent($facts, $metric, $claim['value']);
            }
        }

        // Register month-year phrases in context strings as allowed periods.
        if (preg_match_all('/\b('.self::MONTHS_PATTERN.')\.?\s+(\d{4})\b/i', $value, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $month = $this->monthNumber($match[1]);
                if ($month !== null) {
                    $facts['allowed_months'][sprintf('%04d-%02d', (int) $match[2], $month)] = true;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function handleContextNumber(float $value, array $path, array &$facts, ?string $itemName): void
    {
        $last = (string) ($path[count($path) - 1] ?? '');
        $pathString = implode('.', $path);

        if ($last === 'days' && str_contains($pathString, 'forecast')) {
            $facts['forecast_days'] = (int) $value;

            return;
        }

        if ($last === 'days_until') {
            $this->addNumber($facts, 'days_until', $value);

            return;
        }

        if ($last === 'days_left_in_month') {
            $this->addNumber($facts, 'days_left', $value);

            return;
        }

        $metric = $this->metricForContextPath($path, $itemName);
        if ($metric === null) {
            return;
        }

        $isPercent = str_contains($last, 'percent')
            || $last === 'percentage'
            || $last === 'interest_rate'
            || $last === 'rate'
            || (str_contains($pathString, 'spending_trend') && $last === 'percent');

        if ($isPercent) {
            $this->addPercent($facts, $metric, $value);
        } elseif ($last === 'monthly_equivalent') {
            $this->addAmount($facts, $metric, $value);
        } else {
            $this->addAmount($facts, $metric, $value);
        }
    }

    private function metricForContextPath(array $path, ?string $itemName): ?string
    {
        $last = (string) ($path[count($path) - 1] ?? '');
        $in = fn (string $key): bool => in_array($key, $path, true);

        if ($in('this_month_by_category') && $itemName) {
            $name = strtolower(trim($itemName));

            return match ($last) {
                'amount' => 'category:'.$name,
                'percentage' => 'category_percent:'.$name,
                default => null,
            };
        }

        if ($in('month_over_month_changes') && $itemName) {
            $name = strtolower(trim($itemName));

            return match ($last) {
                'current' => 'category:'.$name,
                'previous' => 'previous_category:'.$name,
                'change', 'change_percent' => 'category_change',
                default => null,
            };
        }

        if ($in('goals')) {
            return match ($last) {
                'target_amount' => 'goal_target',
                'current_amount' => 'goal_current',
                'remaining' => 'goal_remaining',
                'progress_percent' => 'goal_progress',
                'required_monthly' => 'goal_required_monthly',
                default => null,
            };
        }

        if ($in('recurring') && $in('items') && $itemName) {
            $name = strtolower(trim($itemName));

            return match ($last) {
                'amount', 'original_amount' => 'recurring_item:'.$name,
                'monthly_equivalent' => 'recurring_item_monthly:'.$name,
                default => null,
            };
        }

        if ($in('debts') && $in('liabilities') && $itemName) {
            $name = strtolower(trim($itemName));

            return match ($last) {
                'balance', 'amount' => 'debt_item:'.$name,
                'minimum_payment' => 'debt_minimum:'.$name,
                'interest_rate' => 'debt_rate:'.$name,
                default => null,
            };
        }

        if ($in('comparison') && $in('debts') && $itemName) {
            $name = strtolower(trim($itemName));

            return match ($last) {
                'balance' => 'debt_item:'.$name,
                'minimum_payment' => 'debt_minimum:'.$name,
                'interest_rate' => 'debt_rate:'.$name,
                default => null,
            };
        }

        if ($in('comparison') && $in('snowball')) {
            return match ($last) {
                'total_interest' => 'snowball_interest',
                'total_paid' => 'snowball_paid',
                'months' => 'snowball_months',
                default => null,
            };
        }

        if ($in('comparison') && $in('avalanche')) {
            return match ($last) {
                'total_interest' => 'avalanche_interest',
                'total_paid' => 'avalanche_paid',
                'months' => 'avalanche_months',
                default => null,
            };
        }

        if ($in('comparison') && $last === 'estimated_interest_saved') {
            return 'interest_saved';
        }

        if ($in('comparison') && $in('this_month')) {
            return match ($last) {
                'actual_income', 'income' => 'income',
                'actual_expenses', 'actual_expense', 'expense' => 'expenses',
                default => null,
            };
        }

        if ($in('comparison') && $in('previous_month')) {
            return match ($last) {
                'actual_income', 'income' => 'previous_income',
                'actual_expenses', 'actual_expense', 'expense', 'expenses' => 'previous_expenses',
                default => null,
            };
        }

        if ($in('budget')) {
            return match ($last) {
                'monthly_limit' => 'budget_limit',
                'spent' => 'budget_spent',
                'remaining' => 'budget_remaining',
                'used_percent' => 'budget_used',
                default => null,
            };
        }

        if ($in('spending_trend')) {
            return match ($last) {
                'percent' => 'expense_trend',
                'previous_30d_expense' => 'previous_trailing_expense',
                'trailing_30d_expense' => 'trailing_expense',
                default => null,
            };
        }

        if ($in('affordability')) {
            $map = [
                'total_wallet_balance' => 'balance',
                'projected_balance_30_days' => 'projected_balance',
                'lowest_projected_balance_30_days' => 'lowest_balance',
                'budget_remaining' => 'budget_remaining',
                'safe_to_spend_per_day' => 'safe_to_spend_per_day',
                'days_left_in_month' => 'days_left',
                'safe_to_spend_until_payday' => 'safe_to_spend_total',
                'payday_expected_income' => 'expected_income',
            ];
            if (isset($map[$last])) {
                return $map[$last];
            }
        }

        if ($in('upcoming_obligations_30_days') && $itemName) {
            $name = strtolower(trim($itemName));

            return $last === 'amount' ? 'obligation:'.$name : null;
        }

        $map = [
            'total_wallet_balance' => 'balance',
            'month_income' => 'income',
            'month_expenses' => 'expenses',
            'month_net' => 'net',
            'this_month_income' => 'income',
            'this_month_saved' => 'net',
            'scheduled_income_remaining' => 'scheduled_income',
            'scheduled_expense_remaining' => 'scheduled_expenses',
            'projected_month_net' => 'projected_net',
            'savings_rate_percent' => 'savings_rate',
            'net_worth' => 'net_worth',
            'previous_month_expenses' => 'previous_expenses',
            'available_balance' => 'available_balance',
            'expected_income' => 'expected_income',
            'obligations_total' => 'obligations',
            'required_savings_before_payday' => 'payday_required_savings',
            'buffer' => 'payday_buffer',
            'safe_to_spend_total' => 'safe_to_spend_total',
            'safe_to_spend_per_day' => 'safe_to_spend_per_day',
            'projected_balance_after_payday' => 'projected_balance_after_payday',
            'days_until' => 'days_until',
            'starting_balance' => 'starting_balance',
            'projected_balance' => 'projected_balance',
            'expected_expenses' => 'expected_expenses',
            'fixed_expenses' => 'fixed_expenses',
            'variable_expenses' => 'variable_expenses',
            'lowest_balance' => 'lowest_balance',
            'daily_variable_spend' => 'daily_variable_spend',
            'monthly_recurring_income' => 'recurring_income',
            'monthly_recurring_expenses' => 'recurring_expenses',
            'recurring_income_monthly' => 'recurring_income',
            'ytd_income' => 'ytd_income',
        ];

        return $map[$last] ?? null;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $facts
     */
    private function addDerivedTotals(array $context, array &$facts): void
    {
        $rows = $context['debts']['liabilities'] ?? $context['debts']['comparison']['debts'] ?? [];
        if (! is_array($rows) || $rows === []) {
            return;
        }

        $total = 0.0;
        $hasValue = false;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = $row['balance'] ?? $row['amount'] ?? null;
            if (is_int($amount) || is_float($amount)) {
                $total += (float) $amount;
                $hasValue = true;
            }
        }

        if ($hasValue) {
            $this->addAmount($facts, 'total_debt', $total);
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function addDateString(array &$facts, ?string $metric, string $text): void
    {
        foreach ($this->extractDates($text) as $date) {
            if ($date['invalid']) {
                continue;
            }
            if ($date['has_year']) {
                $facts['allowed_dates'][$date['ymd']] = true;
                $facts['allowed_months'][substr($date['ymd'], 0, 7)] = true;
                if ($metric !== null) {
                    $facts['dates'][$metric][] = $date['ymd'];
                }
            }
        }

        if (preg_match_all('/\b('.self::MONTHS_PATTERN.')\.?\s+(\d{4})\b/i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $month = $this->monthNumber($match[1]);
                if ($month !== null) {
                    $facts['allowed_months'][sprintf('%04d-%02d', (int) $match[2], $month)] = true;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function registerMonthLabel(array &$facts, string $label, string $which): void
    {
        $label = trim($label);
        if ($label === '') {
            return;
        }

        $variants = [strtolower($label)];
        if (preg_match('/^([A-Za-z]+)\s+(\d{4})$/', $label, $match)) {
            $month = $this->monthNumber($match[1]);
            if ($month !== null) {
                $year = (int) $match[2];
                $facts['allowed_months'][sprintf('%04d-%02d', $year, $month)] = true;
                $full = $this->monthName($month, false);
                $short = $this->monthName($month, true);
                foreach ([$full.' '.$year, $short.' '.$year, $full, $short] as $variant) {
                    $variants[] = strtolower($variant);
                }
            }
        } elseif (preg_match('/^([A-Za-z]+)$/', $label, $match)) {
            $month = $this->monthNumber($match[1]);
            if ($month !== null) {
                $variants[] = strtolower($this->monthName($month, false));
                $variants[] = strtolower($this->monthName($month, true));
            }
        }

        foreach (array_unique($variants) as $variant) {
            if ($variant !== '' && ! in_array($variant, $facts['month_labels'][$which], true)) {
                $facts['month_labels'][$which][] = $variant;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function addValueToMetric(array &$facts, string $metric, string $value): void
    {
        $dates = $this->extractDates($value);
        foreach ($dates as $date) {
            if ($date['invalid']) {
                continue;
            }
            if ($date['has_year']) {
                $facts['allowed_dates'][$date['ymd']] = true;
                $facts['allowed_months'][substr($date['ymd'], 0, 7)] = true;
                $facts['dates'][$metric][] = $date['ymd'];
            }
        }

        $amounts = $this->extractAmountClaims($value);
        foreach ($amounts as $claim) {
            $this->addAmount($facts, $metric, $claim['value']);
        }

        $percents = $this->extractPercentClaims($value);
        foreach ($percents as $claim) {
            $this->addPercent($facts, $metric, $claim['value']);
        }

        $spans = [];
        foreach ($amounts as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($percents as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($dates as $date) {
            $spans[] = [$date['start'], $date['end']];
        }
        foreach ($this->monthYearSpans($value) as $span) {
            $spans[] = $span;
        }
        foreach ($this->durationSpans($value) as $span) {
            $spans[] = $span;
        }

        $masked = $this->maskSpans($value, $spans);
        foreach ($this->extractNumbers($masked) as $claim) {
            $this->addNumber($facts, $metric, $claim['value']);
        }
    }

    /**
     * Indexes verified values from the deterministic local reply text.
     *
     * @param  array<string, mixed>  $facts
     */
    private function indexVerifiedText(string $text, array &$facts): void
    {
        $dates = $this->extractDates($text);
        foreach ($dates as $date) {
            if ($date['invalid']) {
                continue;
            }
            if ($date['has_year']) {
                $facts['allowed_dates'][$date['ymd']] = true;
                $facts['allowed_months'][substr($date['ymd'], 0, 7)] = true;
            }
        }

        if (preg_match_all('/\b('.self::MONTHS_PATTERN.')\.?\s+(\d{4})\b/i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $month = $this->monthNumber($match[1]);
                if ($month !== null) {
                    $facts['allowed_months'][sprintf('%04d-%02d', (int) $match[2], $month)] = true;
                }
            }
        }

        foreach ($this->extractAmountClaims($text) as $claim) {
            $metric = $this->metricForClaim($text, $claim, $facts);
            if ($metric !== null) {
                $this->addAmount($facts, $metric, $claim['value']);
            }
        }

        foreach ($this->extractPercentClaims($text) as $claim) {
            $metric = $this->metricForClaim($text, $claim, $facts);
            if ($metric !== null) {
                $this->addPercent($facts, $metric, $claim['value']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function validateText(string $text, array $facts, string $baseCurrency): bool
    {
        if (! $this->validatePeriod($text, $facts)) {
            return false;
        }

        if (! $this->textCurrencyAllowed($text, $baseCurrency)) {
            return false;
        }

        $dates = $this->extractDates($text);
        if (! $this->datesAllowed($dates, $facts, null)) {
            return false;
        }

        $amounts = $this->extractAmountClaims($text);
        foreach ($amounts as $claim) {
            if (! $this->currencyMatches($claim, $baseCurrency)) {
                return false;
            }
            $metric = $this->metricForClaim($text, $claim, $facts);
            if ($metric === null) {
                return false;
            }
            if (! $this->matchesValue($claim['value'], $facts['amounts'][$metric] ?? [])) {
                return false;
            }
        }

        $percents = $this->extractPercentClaims($text);
        foreach ($percents as $claim) {
            $metric = $this->metricForClaim($text, $claim, $facts);
            if ($metric !== null && ($facts['percents'][$metric] ?? []) !== []) {
                if (! $this->matchesValue($claim['value'], $facts['percents'][$metric])) {
                    return false;
                }

                continue;
            }

            if ($this->looksLikeAdvice($text)) {
                continue;
            }

            $matchedAny = false;
            foreach ($facts['percents'] as $values) {
                if ($this->matchesValue($claim['value'], $values)) {
                    $matchedAny = true;
                    break;
                }
            }
            if (! $matchedAny) {
                return false;
            }
        }

        $spans = [];
        foreach ($amounts as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($percents as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($dates as $date) {
            $spans[] = [$date['start'], $date['end']];
        }
        foreach ($this->monthYearSpans($text) as $span) {
            $spans[] = $span;
        }
        foreach ($this->durationSpans($text) as $span) {
            $spans[] = $span;
        }

        $masked = $this->maskSpans($text, $spans);
        foreach ($this->extractNumbers($masked) as $claim) {
            $metric = $this->metricForClaim($text, $claim, $facts);
            if ($metric === null) {
                continue;
            }
            if (! $this->matchesValue($claim['value'], $facts['numbers'][$metric] ?? [])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function validateFigure(string $label, string $value, array $facts, string $baseCurrency): bool
    {
        if (! $this->validatePeriod($label.' '.$value, $facts)) {
            return false;
        }

        if (! $this->textCurrencyAllowed($label.' '.$value, $baseCurrency)) {
            return false;
        }

        $dates = $this->extractDates($value);
        $amounts = $this->extractAmountClaims($value);
        $percents = $this->extractPercentClaims($value);
        $metric = $this->metricForLabel($label, $facts);

        if (! $this->datesAllowed($dates, $facts, $metric)) {
            return false;
        }

        foreach ($amounts as $claim) {
            if (! $this->currencyMatches($claim, $baseCurrency)) {
                return false;
            }
        }

        $spans = [];
        foreach ($amounts as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($percents as $claim) {
            $spans[] = [$claim['start'], $claim['end']];
        }
        foreach ($dates as $date) {
            $spans[] = [$date['start'], $date['end']];
        }
        foreach ($this->monthYearSpans($value) as $span) {
            $spans[] = $span;
        }
        foreach ($this->durationSpans($value) as $span) {
            $spans[] = $span;
        }
        $masked = $this->maskSpans($value, $spans);
        $numbers = $this->extractNumbers($masked);

        if ($metric === null) {
            if ($amounts === [] && $percents === [] && $numbers === [] && $dates === []) {
                return true;
            }

            $local = $facts['local_figures'][$this->normaliseLabel($label)] ?? null;
            if ($local === null) {
                return false;
            }

            return $this->normaliseFigureValue($value) === $this->normaliseFigureValue((string) $local['value']);
        }

        foreach ($amounts as $claim) {
            if (! $this->matchesValue($claim['value'], $facts['amounts'][$metric] ?? [])) {
                return false;
            }
        }
        foreach ($percents as $claim) {
            if (! $this->matchesValue($claim['value'], $facts['percents'][$metric] ?? [])) {
                return false;
            }
        }
        foreach ($numbers as $claim) {
            if (! $this->matchesValue($claim['value'], $facts['numbers'][$metric] ?? [])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function validatePeriod(string $text, array $facts): bool
    {
        $forecastDays = $facts['forecast_days'] ?? null;
        if ($forecastDays !== null && $forecastDays > 0) {
            $pattern = '/\b(?:next|in|within|over|for)\s+(\d{1,3})[\s-]+days?\b|\b(\d{1,3})[\s-]+day\b|\b(\d{1,3})d\b/i';
            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $days = null;
                    foreach ([1, 2, 3] as $index) {
                        if (isset($match[$index]) && $match[$index][0] !== '') {
                            $days = (int) $match[$index][0];
                            break;
                        }
                    }
                    if ($days === null) {
                        continue;
                    }
                    $position = $match[0][1];
                    if ($this->mentionsForecast($text, $position, strlen($match[0][0])) && $days !== (int) $forecastDays) {
                        return false;
                    }
                }
            }
        }

        if (preg_match_all('/\b('.self::MONTHS_PATTERN.')\.?\s+(\d{4})\b/i', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $month = $this->monthNumber($match[1]);
                if ($month === null) {
                    return false;
                }
                $key = sprintf('%04d-%02d', (int) $match[2], $month);
                if (! isset($facts['allowed_months'][$key])) {
                    return false;
                }
            }
        }

        if (preg_match_all('/\b(?:in|during|for|of)\s+('.self::MONTHS_PATTERN.')\b(?!\s+\d)/i', $text, $matches, PREG_SET_ORDER)) {
            $allowedMonths = [];
            foreach (array_keys($facts['allowed_months']) as $key) {
                $allowedMonths[(int) substr($key, 5, 2)] = true;
            }
            foreach ($matches as $match) {
                $month = $this->monthNumber($match[1]);
                if ($month === null || ! isset($allowedMonths[$month])) {
                    return false;
                }
            }
        }

        return true;
    }

    private function mentionsForecast(string $text, int $position, int $length): bool
    {
        [$sentence] = $this->sentenceAround($text, $position, $position + $length);

        return (bool) preg_match('/\b(?:forecast|projected|projection|future|cash\s*flow|balance)\b/i', $sentence);
    }

    /**
     * @param  array<int, array<string, mixed>>  $dates
     * @param  array<string, mixed>  $facts
     */
    private function datesAllowed(array $dates, array $facts, ?string $metric): bool
    {
        foreach ($dates as $date) {
            if ($date['invalid']) {
                return false;
            }

            if ($metric !== null && ($facts['dates'][$metric] ?? []) !== []) {
                $candidates = $facts['dates'][$metric];
                $matched = false;
                foreach ($candidates as $candidate) {
                    if ($date['has_year'] ? $date['ymd'] === $candidate : substr($candidate, 5) === $date['md']) {
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    return false;
                }

                continue;
            }

            if ($date['has_year']) {
                if (! isset($facts['allowed_dates'][$date['ymd']])) {
                    return false;
                }
            } else {
                $matched = false;
                foreach (array_keys($facts['allowed_dates']) as $candidate) {
                    if (substr($candidate, 5) === $date['md']) {
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $claim
     * @param  array<string, mixed>  $facts
     */
    private function metricForClaim(string $text, array $claim, array $facts): ?string
    {
        [$sentence, $sentenceStart] = $this->sentenceAround($text, $claim['start'], $claim['end']);
        $start = max(0, $claim['start'] - $sentenceStart);
        $end = max($start, $claim['end'] - $sentenceStart);
        $aliases = $facts['all_aliases'] ?? $this->aliasMap();
        $metric = $this->closestAlias($sentence, $start, $end, $aliases);

        if (($claim['type'] ?? '') === 'percent'
            && in_array($metric, ['category_share', 'expenses', 'category_change'], true)) {
            $category = $this->closestAlias($sentence, $start, $end, $aliases, 'category:');
            if ($category !== null) {
                $metric = 'category_percent:'.substr($category, strlen('category:'));
            } elseif ($metric === 'expenses' && str_contains(strtolower($sentence), 'of recorded expenses')) {
                $metric = 'category_share';
            }
        }

        $period = $this->nearbyPeriod($sentence, $start, $end, $facts);
        if ($period === 'previous' && $metric !== null) {
            $metric = match ($metric) {
                'income' => 'previous_income',
                'expenses' => 'previous_expenses',
                'net' => 'previous_net',
                default => 'previous_'.$metric,
            };
        }

        return $metric;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function metricForLabel(string $label, array $facts): ?string
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }

        return $this->closestAlias($label, 0, strlen($label), $facts['all_aliases'] ?? $this->aliasMap());
    }

    /**
     * @param  array<string, string>  $aliases
     */
    private function closestAlias(string $sentence, int $start, int $end, array $aliases, ?string $metricPrefix = null): ?string
    {
        $bestMetric = null;
        $bestDistance = PHP_INT_MAX;
        $bestLength = -1;

        foreach ($aliases as $alias => $metric) {
            if ($metricPrefix !== null && ! str_starts_with($metric, $metricPrefix)) {
                continue;
            }
            $pattern = '/(?<![a-z0-9])'.preg_quote($alias, '/').'(?![a-z0-9])/iu';
            if (! preg_match_all($pattern, $sentence, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($matches[0] as [$matched, $offset]) {
                $aliasStart = $offset;
                $aliasEnd = $offset + strlen($matched);
                if ($aliasEnd <= $start) {
                    $distance = $start - $aliasEnd;
                } elseif ($aliasStart >= $end) {
                    $distance = $aliasStart - $end;
                } else {
                    $distance = 0;
                }
                $length = strlen($alias);
                if ($distance < $bestDistance || ($distance === $bestDistance && $length > $bestLength)) {
                    $bestMetric = $metric;
                    $bestDistance = $distance;
                    $bestLength = $length;
                }
            }
        }

        return $bestMetric;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function nearbyPeriod(string $sentence, int $start, int $end, array $facts): ?string
    {
        $patterns = [
            'previous' => ['/\blast month\b/i', '/\bprevious month\b/i', '/\bprior month\b/i'],
            'current' => ['/\bthis month\b/i', '/\bcurrent month\b/i'],
        ];
        foreach ($facts['month_labels']['previous'] ?? [] as $label) {
            $patterns['previous'][] = '/(?<![a-z0-9])'.preg_quote($label, '/').'(?![a-z0-9])/i';
        }
        foreach ($facts['month_labels']['current'] ?? [] as $label) {
            $patterns['current'][] = '/(?<![a-z0-9])'.preg_quote($label, '/').'(?![a-z0-9])/i';
        }

        $distances = ['previous' => PHP_INT_MAX, 'current' => PHP_INT_MAX];
        foreach ($patterns as $period => $list) {
            foreach ($list as $pattern) {
                if (! preg_match_all($pattern, $sentence, $matches, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                foreach ($matches[0] as [$matched, $offset]) {
                    $phraseStart = $offset;
                    $phraseEnd = $offset + strlen($matched);
                    if ($phraseEnd <= $start) {
                        $distance = $start - $phraseEnd;
                    } elseif ($phraseStart >= $end) {
                        $distance = $phraseStart - $end;
                    } else {
                        $distance = 0;
                    }
                    $distances[$period] = min($distances[$period], $distance);
                }
            }
        }

        if ($distances['previous'] === PHP_INT_MAX && $distances['current'] === PHP_INT_MAX) {
            return null;
        }

        return $distances['previous'] < $distances['current'] ? 'previous' : 'current';
    }

    /**
     * @return array{0:string, 1:int}
     */
    private function sentenceAround(string $text, int $start, int $end): array
    {
        $prefix = substr($text, 0, $start);
        $sentenceStart = 0;
        if (preg_match_all('/[.!?](?=\s+[A-Z]|\s*$)|[\n;]/', $prefix, $matches, PREG_OFFSET_CAPTURE)) {
            $last = $matches[0][count($matches[0]) - 1];
            $sentenceStart = $last[1] + strlen($last[0]);
        }

        $suffix = substr($text, $end);
        $sentenceEnd = strlen($text);
        if (preg_match('/[.!?](?=\s+[A-Z]|\s*$)|[\n;]/', $suffix, $match, PREG_OFFSET_CAPTURE)) {
            $sentenceEnd = $end + $match[0][1] + strlen($match[0][0]);
        }

        return [substr($text, $sentenceStart, $sentenceEnd - $sentenceStart), $sentenceStart];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractAmountClaims(string $text): array
    {
        $symbols = array_keys(self::CURRENCY_SYMBOLS);
        usort($symbols, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $symbolPattern = implode('|', array_map(fn (string $symbol): string => preg_quote($symbol, '/'), $symbols));
        $codes = implode('|', self::CURRENCY_CODES);
        $number = '[+-]?\d[\d,]*(?:\.\d+)?';
        $currency = '(?:'.$symbolPattern.'|(?<![A-Za-z])(?:'.$codes.'))';

        $patterns = [
            '/(?<sign>-?)(?<cur>'.$currency.')(?![A-Za-z])\s*(?<num>'.$number.')/iu',
            '/(?<![A-Za-z0-9.])(?<num>'.$number.')\s*(?<cur>'.$currency.')(?![A-Za-z])/iu',
        ];

        $claims = [];
        foreach ($patterns as $pattern) {
            if (! preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $match) {
                $raw = $match[0][0];
                $start = $match[0][1];
                $end = $start + strlen($raw);
                $overlaps = false;
                foreach ($claims as $existing) {
                    if ($start < $existing['end'] && $end > $existing['start']) {
                        $overlaps = true;
                        break;
                    }
                }
                if ($overlaps) {
                    continue;
                }

                $value = (float) str_replace(',', '', $match['num'][0]);
                if (isset($match['sign']) && $match['sign'][0] === '-' && $value > 0) {
                    $value = -$value;
                }

                $claims[] = [
                    'type' => 'amount',
                    'value' => $value,
                    'currency' => $this->currencyCode($match['cur'][0]),
                    'start' => $start,
                    'end' => $end,
                    'raw' => $raw,
                ];
            }
        }

        usort($claims, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        return $claims;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractPercentClaims(string $text): array
    {
        $claims = [];
        if (preg_match_all('/(?<![\w.])(?<num>[+-]?\d[\d,]*(?:\.\d+)?)\s*%/u', $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $raw = $match[0][0];
                $start = $match[0][1];
                $claims[] = [
                    'type' => 'percent',
                    'value' => (float) str_replace(',', '', $match['num'][0]),
                    'start' => $start,
                    'end' => $start + strlen($raw),
                    'raw' => $raw,
                ];
            }
        }

        return $claims;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractDates(string $text): array
    {
        $patterns = [
            ['pattern' => '/(?<!\d)(?<y>\d{4})-(?<m>\d{2})-(?<d>\d{2})(?!\d)/', 'kind' => 'iso'],
            ['pattern' => '/\b(?<mon>'.self::MONTHS_PATTERN.')\.?\s+(?<d>\d{1,2})(?!\d)(?:st|nd|rd|th)?(?:,\s*(?<y>\d{4}))?\b/i', 'kind' => 'month_first'],
            ['pattern' => '/\b(?<d>\d{1,2})(?!\d)(?:st|nd|rd|th)?\s+(?<mon>'.self::MONTHS_PATTERN.')\.?(?:,\s*(?<y>\d{4}))?\b/i', 'kind' => 'day_first'],
        ];

        $dates = [];
        foreach ($patterns as $config) {
            if (! preg_match_all($config['pattern'], $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $match) {
                $raw = $match[0][0];
                $start = $match[0][1];
                $end = $start + strlen($raw);
                $overlaps = false;
                foreach ($dates as $existing) {
                    if ($start < $existing['end'] && $end > $existing['start']) {
                        $overlaps = true;
                        break;
                    }
                }
                if ($overlaps) {
                    continue;
                }

                if ($config['kind'] === 'iso') {
                    $year = (int) $match['y'][0];
                    $month = (int) $match['m'][0];
                    $day = (int) $match['d'][0];
                    $hasYear = true;
                } else {
                    $month = $this->monthNumber($match['mon'][0]) ?? 0;
                    $day = (int) $match['d'][0];
                    $year = isset($match['y']) && $match['y'][0] !== '' ? (int) $match['y'][0] : null;
                    $hasYear = $year !== null;
                }

                $invalid = $month < 1 || $month > 12 || ! checkdate($month, max(1, $day), $year ?? 2024);
                $ymd = null;
                if ($hasYear && ! $invalid) {
                    $ymd = sprintf('%04d-%02d-%02d', $year, $month, $day);
                }

                $dates[] = [
                    'start' => $start,
                    'end' => $end,
                    'raw' => $raw,
                    'has_year' => $hasYear,
                    'ymd' => $ymd,
                    'md' => sprintf('%02d-%02d', $month, $day),
                    'invalid' => $invalid,
                ];
            }
        }

        usort($dates, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        return $dates;
    }

    /**
     * @return array<int, array{0:int, 1:int}>
     */
    private function monthYearSpans(string $text): array
    {
        $spans = [];
        if (preg_match_all('/\b(?:'.self::MONTHS_PATTERN.')\.?\s+\d{4}\b/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$raw, $offset]) {
                $spans[] = [$offset, $offset + strlen($raw)];
            }
        }

        return $spans;
    }

    /**
     * @return array<int, array{0:int, 1:int}>
     */
    private function durationSpans(string $text): array
    {
        $spans = [];
        $patterns = [
            '/\b\d{1,3}\s*[-–]\s*\d{1,3}\b/u',
            '/\b\d[\d,]*(?:\.\d+)?\s*[-]?\s*(?:days?|d|weeks?|w|months?|mo|years?|y|hours?|hrs?|minutes?|mins?|seconds?|secs?|items?|bills?|transactions?|categories?|goals?|questions?|follow-up|accounts?|wallets?|payments?|times?)\b/iu',
            '/\b\d+(?:st|nd|rd|th)\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [$raw, $offset]) {
                    $spans[] = [$offset, $offset + strlen($raw)];
                }
            }
        }

        return $spans;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractNumbers(string $maskedText): array
    {
        $claims = [];
        if (! preg_match_all('/(?<![\w.,])(?<num>[+-]?\d[\d,]*(?:\.\d+)?)(?![\w])/u', $maskedText, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $match) {
            $raw = $match[0][0];
            $start = $match[0][1];
            $claims[] = [
                'type' => 'number',
                'value' => (float) str_replace(',', '', $match['num'][0]),
                'start' => $start,
                'end' => $start + strlen($raw),
                'raw' => $raw,
            ];
        }

        return $claims;
    }

    /**
     * @param  array<int, array{0:int, 1:int}>  $spans
     */
    private function maskSpans(string $text, array $spans): string
    {
        $spans = array_values(array_filter($spans, fn (array $span): bool => $span[1] > $span[0]));
        usort($spans, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $result = '';
        $cursor = 0;
        $length = strlen($text);
        foreach ($spans as [$start, $end]) {
            $start = max(0, min($length, $start));
            $end = max($start, min($length, $end));
            if ($start < $cursor) {
                $start = $cursor;
                if ($end <= $start) {
                    continue;
                }
            }
            $result .= substr($text, $cursor, $start - $cursor);
            $result .= str_repeat(' ', $end - $start);
            $cursor = $end;
        }
        $result .= substr($text, $cursor);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $claim
     */
    private function currencyMatches(array $claim, string $baseCurrency): bool
    {
        $code = $claim['currency'] ?? null;

        return is_string($code) && strtoupper($code) === $baseCurrency;
    }

    private function textCurrencyAllowed(string $text, string $baseCurrency): bool
    {
        foreach (self::CURRENCY_CODES as $code) {
            if ($code === $baseCurrency) {
                continue;
            }
            if (preg_match('/(?<![A-Za-z])'.$code.'(?![A-Za-z])/i', $text)) {
                return false;
            }
        }

        return true;
    }

    private function currencyCode(string $token): ?string
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $upper = strtoupper($token);
        if (in_array($upper, self::CURRENCY_CODES, true)) {
            return $upper;
        }

        $symbols = array_keys(self::CURRENCY_SYMBOLS);
        usort($symbols, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($symbols as $symbol) {
            if (str_starts_with($token, $symbol) || str_starts_with($upper, strtoupper($symbol))) {
                return self::CURRENCY_SYMBOLS[$symbol];
            }
        }

        return null;
    }

    private function looksLikeAdvice(string $text): bool
    {
        return (bool) preg_match('/\b(?:cut|reduce|lower|save|saving|test|try|consider|aim|target|limit|avoid|allocate|compare|at least|at most|up to|for example|spend less)\b/i', $text);
    }

    /**
     * @param  array<int, float|int|string>  $candidates
     */
    private function matchesValue(float $value, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if (! is_numeric($candidate)) {
                continue;
            }
            $candidate = (float) $candidate;
            $tolerance = max(0.01, abs($candidate) * 0.001);
            if (abs($value - $candidate) <= $tolerance) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function addAmount(array &$facts, string $metric, float $value): void
    {
        $facts['amounts'][$metric][] = $value;
        $facts['numbers'][$metric][] = $value;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function addPercent(array &$facts, string $metric, float $value): void
    {
        $facts['percents'][$metric][] = $value;
        $facts['numbers'][$metric][] = $value;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function addNumber(array &$facts, string $metric, float $value): void
    {
        $facts['numbers'][$metric][] = $value;
    }

    private function normaliseLabel(string $label): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $label)));
    }

    private function normaliseFigureValue(string $value): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));
    }

    private function monthNumber(string $name): ?int
    {
        $key = strtolower(substr(trim($name), 0, 3));

        return [
            'jan' => 1,
            'feb' => 2,
            'mar' => 3,
            'apr' => 4,
            'may' => 5,
            'jun' => 6,
            'jul' => 7,
            'aug' => 8,
            'sep' => 9,
            'oct' => 10,
            'nov' => 11,
            'dec' => 12,
        ][$key] ?? null;
    }

    private function monthName(int $month, bool $short): string
    {
        $names = [
            1 => ['January', 'Jan'],
            2 => ['February', 'Feb'],
            3 => ['March', 'Mar'],
            4 => ['April', 'Apr'],
            5 => ['May', 'May'],
            6 => ['June', 'Jun'],
            7 => ['July', 'Jul'],
            8 => ['August', 'Aug'],
            9 => ['September', 'Sep'],
            10 => ['October', 'Oct'],
            11 => ['November', 'Nov'],
            12 => ['December', 'Dec'],
        ];

        return $names[$month][$short ? 1 : 0] ?? '';
    }

    /**
     * @return array<string, string>
     */
    private function aliasMap(): array
    {
        static $aliases = null;
        if ($aliases !== null) {
            return $aliases;
        }

        $groups = [
            'balance' => [
                'total wallet balance', 'wallet balance', 'wallet balances', 'total balance',
                'cash balance', 'across your wallets', 'across your wallet', 'in your wallets',
                'your wallets', 'wallets', 'balance today', 'available converted wallet balance',
                'wallet', 'balance',
            ],
            'available_balance' => ['available balance', 'payday available balance', 'available converted balance'],
            'balance_after_purchase' => ['balance after purchase', 'after this purchase the balance', 'balance after buying'],
            'projected_balance_after_purchase' => ['projected balance after the purchase', 'projected balance after purchase', 'after the purchase would be'],
            'income' => [
                'recorded income this month', 'recorded income', 'this month income', 'monthly income',
                'month income', 'income this month', 'income', 'earned', 'earnings', 'salary', 'paycheck',
            ],
            'previous_income' => ['last month income', 'previous month income', 'previous income', 'income last month'],
            'expenses' => [
                'recorded expenses this month', 'recorded expenses', 'this month expenses', 'monthly expenses',
                'month expenses', 'expenses this month', 'recorded spending', 'spending this month',
                'spent this month', 'spending', 'expenses', 'expense',
            ],
            'previous_expenses' => [
                'recorded expenses last month', 'last month expenses', 'previous month expenses',
                'previous expenses', 'expenses last month',
            ],
            'net' => [
                'net this month', 'net monthly', 'monthly net', 'this month saved', 'saved this month',
                'amount saved', 'savings amount', 'net', 'saved', 'savings',
            ],
            'savings_rate' => ['savings rate'],
            'projected_net' => ['projected month net', 'projected monthly net', 'projected net'],
            'scheduled_income' => ['scheduled recurring income', 'scheduled income remaining', 'scheduled income still due', 'scheduled income'],
            'scheduled_expenses' => ['scheduled bills still due', 'scheduled expenses remaining', 'scheduled expense remaining', 'scheduled expenses', 'scheduled expense', 'scheduled bills'],
            'net_worth' => ['net worth'],
            'top_category' => ['largest spending category', 'top spending category', 'largest category', 'top category', 'top category amount'],
            'category_share' => ['of recorded expenses', 'share of spending', 'share of recorded expenses'],
            'category_change' => ['category increase', 'category change', 'increased by', 'increase of', 'higher than'],
            'budget_limit' => ['monthly budget limit', 'budget limit', 'monthly budget', 'budget is', 'your budget', 'budget'],
            'budget_spent' => ['budget spent', 'spent against budget'],
            'budget_remaining' => ['left in budget', 'budget remaining', 'remaining budget', 'left to spend'],
            'budget_used' => ['budget used', 'of budget used'],
            'budget_per_day' => ['budget per day', 'budget / day', 'spend about'],
            'safe_to_spend_per_day' => [
                'safe to spend per day', 'safe-to-spend per day', 'safe to spend / day',
                'safe to spend about', 'safely spend', 'safe daily spend', 'safe-to-spend allowance',
            ],
            'safe_to_spend_total' => [
                'safe to spend total', 'safe-to-spend total', 'total safe to spend',
                'safe to spend until payday', 'safe to spend allowance',
            ],
            'obligations' => [
                'bills before payday', 'bills due before payday', 'bills due before',
                'obligations before payday', 'obligations total', 'bills before',
                'upcoming bills', 'bills due', 'bills',
            ],
            'payday_required_savings' => ['required savings reserve', 'required savings before payday', 'required savings'],
            'payday_buffer' => ['preferred cash buffer', 'cash buffer', 'buffer'],
            'expected_income' => ['expected income on payday', 'payday expected income', 'expected income'],
            'expected_expenses' => ['expected expenses'],
            'projected_balance_after_payday' => ['projected balance after payday', 'projected after payday', 'after payday balance', 'projected after payday'],
            'days_until' => ['days until payday', 'days until', 'days away'],
            'days_left' => ['days left in month', 'days left', 'days remaining'],
            'projected_balance' => [
                'projected balance in 30 days', 'projected balance (30d)', 'projected 30-day balance',
                '30-day projected balance', 'projected balance in 60 days', 'projected balance in 90 days',
                'projected balance', 'projected 30 day balance', '30 day projected balance',
            ],
            'lowest_balance' => ['lowest projected balance', 'lowest projected', 'lowest balance'],
            'starting_balance' => ['starting balance'],
            'fixed_expenses' => ['fixed expenses', 'fixed expense', 'fixed bills'],
            'variable_expenses' => ['variable expenses', 'variable expense', 'variable spending', 'variable spend', 'non-recurring spending'],
            'daily_variable_spend' => ['daily variable spend', 'daily variable spending', 'variable spending estimate'],
            'recurring_income' => ['recurring income monthly', 'active recurring income', 'monthly recurring income', 'recurring income'],
            'recurring_expenses' => [
                'recurring bills total', 'recurring bills / month', 'active recurring bills total',
                'monthly recurring expenses', 'recurring expenses', 'recurring expense',
                'active recurring bills', 'recurring bills', 'recurring bill',
            ],
            'recurring_count' => ['active bills', 'number of bills'],
            'next_payday' => ['next payday'],
            'next_due' => ['next due'],
            'upcoming_obligations' => ['upcoming obligations', 'upcoming obligations 30 days'],
            'total_debt' => ['total recorded debt', 'total debt'],
            'snowball_interest' => ['snowball interest'],
            'avalanche_interest' => ['avalanche interest'],
            'interest_saved' => ['saves the most interest', 'estimated interest saved', 'less than snowball', 'interest saved'],
            'ytd_income' => ['year-to-date income', 'ytd income', 'year to date income'],
            'goal_target' => ['goal target', 'target amount', 'savings target', 'target'],
            'goal_current' => ['current amount', 'saved toward', 'saved so far', 'current goal'],
            'goal_remaining' => ['goal remaining', 'remaining amount', 'still needed', 'remaining goal'],
            'goal_required_monthly' => ['required monthly', 'needs per month', 'required per month', 'per month to meet'],
            'goal_progress' => ['goal progress', 'progress percent', 'progress'],
            'goal_projection' => ['projected completion'],
            'purchase' => ['one-time purchase', 'purchase price', 'this purchase', 'purchase', 'buying', 'buy'],
            'monthly_savings' => ['monthly savings', 'save monthly', 'savings per month'],
            'potential_saving' => ['potential 10% saving', 'potential saving'],
            'difference' => ['difference'],
            'income_change' => ['income change'],
            'expense_change' => ['expense change'],
        ];

        $aliases = [];
        foreach ($groups as $metric => $list) {
            foreach ($list as $alias) {
                $aliases[strtolower($alias)] = $metric;
            }
        }
        uksort($aliases, fn (string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));

        return $aliases;
    }
}
