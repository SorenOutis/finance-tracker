<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDownRight,
    ArrowRight,
    ArrowUpRight,
    Activity,
    BadgeCheck,
    BellRing,
    Bot,
    Brain,
    CalendarClock,
    Copy,
    CreditCard,
    Lightbulb,
    ReceiptText,
    Sparkles,
    Target,
    TrendingDown,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTabs from '@/components/SectionTabs.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { insightTabs } from '@/lib/sectionTabs';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface Insight {
    id: string;
    type: string;
    severity: 'danger' | 'warning' | 'info' | 'success';
    title: string;
    message: string;
    metric?: string | null;
    action_label?: string | null;
    action_url?: string | null;
    transactions?: {
        id: number;
        type: string;
        amount: number;
        date: string;
        category?: string | null;
        description?: string | null;
    }[];
}

interface CategoryItem {
    category: string;
    amount: number;
    percentage: number;
}

interface CategoryChange {
    category: string;
    current: number;
    previous: number;
    change: number;
    change_percent: number | null;
}

interface Goal {
    id: number;
    name: string;
    target_amount: number;
    current_amount: number;
    progress_percent: number;
    deadline?: string | null;
    required_monthly?: number | null;
    projected_completion?: string | null;
    on_track?: boolean | null;
}

interface Props {
    insights: Insight[];
    month: {
        label: string;
        income: number;
        expense: number;
        net: number;
        actual_expense: number;
        savings_rate: number | null;
    };
    categories: CategoryItem[];
    categoryChanges: CategoryChange[];
    recurringExpenseMonthly: number;
    goals: Goal[];
    forecastSummary: {
        days: number;
        projected_balance: number;
        expected_income: number;
        expected_expenses: number;
        lowest_balance: number;
        lowest_balance_date: string;
        negative_balance_dates: string[];
        risk: string;
        has_sufficient_data: boolean;
    };
    hasHistory: boolean;
    aiEnabled: boolean;
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'AI Insights', href: '/insights' },
];

const severityStyles: Record<string, string> = {
    danger: 'border-fin-loss/30 bg-fin-loss/[0.04]',
    warning: 'border-primary/30 bg-primary/[0.04]',
    info: 'border-border/60 bg-card',
    success: 'border-fin-gain/30 bg-fin-gain/[0.04]',
};

const severityText: Record<string, string> = {
    danger: 'text-fin-loss',
    warning: 'text-primary',
    info: 'text-muted-foreground',
    success: 'text-fin-gain',
};

const severityIcon = (severity: string) => {
    if (severity === 'danger' || severity === 'warning') return AlertTriangle;
    if (severity === 'success') return BadgeCheck;
    return Lightbulb;
};

const typeIcon = (type: string) => {
    switch (type) {
        case 'spending_trend':
            return TrendingUp;
        case 'spending_behavior':
            return ReceiptText;
        case 'budget':
            return Target;
        case 'savings':
        case 'goal':
            return Wallet;
        case 'recurring':
        case 'upcoming_bills':
            return CalendarClock;
        case 'unusual_transaction':
        case 'duplicate':
            return Copy;
        case 'forecast':
            return TrendingDown;
        default:
            return Activity;
    }
};

const topCategories = computed(() => props.categories.slice(0, 5));

const changeRows = computed(() =>
    props.categoryChanges
        .filter((row) => row.previous > 0 || row.current > 0)
        .slice(0, 6),
);

const riskLabel = computed(() => {
    switch (props.forecastSummary.risk) {
        case 'high':
            return 'At risk';
        case 'medium':
            return 'Watch closely';
        default:
            return 'Stable';
    }
});

const riskClass = computed(() => {
    if (props.forecastSummary.risk === 'high') {
        return 'bg-fin-loss/12 text-fin-loss';
    }
    if (props.forecastSummary.risk === 'medium') {
        return 'bg-primary/12 text-primary';
    }
    return 'bg-fin-gain/12 text-fin-gain';
});
</script>

<template>
    <Head title="AI Insights" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="px-4 pt-4 sm:px-8 sm:pt-6">
            <SectionTabs :tabs="insightTabs" />
        </div>

        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <PageHeader
                eyebrow="Financial Intelligence"
                title="Your Financial"
                accent="Intelligence"
                :icon="Brain"
            >
                Explainable insights generated from your recorded transactions
                for
                <span class="font-bold text-foreground">{{ month.label }}</span
                >. Every statement is tied to real numbers.
                <template #actions>
                    <Link
                        href="/copilot"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98]"
                    >
                        <Sparkles class="h-3.5 w-3.5" />
                        Ask Copilot
                    </Link>
                </template>
            </PageHeader>

            <!-- Summary cards -->
            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Net this month
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-bold sm:text-lg"
                        :class="
                            month.net >= 0 ? 'text-fin-gain' : 'text-fin-loss'
                        "
                    >
                        {{ formatCurrency(month.net) }}
                    </p>
                    <p class="mt-0.5 text-[9px] text-muted-foreground">
                        Income {{ formatCurrency(month.income) }} · Expenses
                        {{ formatCurrency(month.expense) }}
                    </p>
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Savings rate
                    </p>
                    <p class="mt-1 font-mono text-base font-bold sm:text-lg">
                        {{
                            month.savings_rate !== null
                                ? month.savings_rate.toFixed(1) + '%'
                                : '—'
                        }}
                    </p>
                    <p class="mt-0.5 text-[9px] text-muted-foreground">
                        {{
                            month.savings_rate !== null &&
                            month.savings_rate >= 20
                                ? 'At or above the 20% target'
                                : 'A common target is 20%'
                        }}
                    </p>
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Recurring bills / month
                    </p>
                    <p class="mt-1 font-mono text-base font-bold sm:text-lg">
                        {{ formatCurrency(recurringExpenseMonthly) }}
                    </p>
                    <Link
                        href="/bills"
                        class="mt-0.5 inline-block text-[9px] font-semibold text-primary hover:underline"
                        >Review bills →</Link
                    >
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        30-day projected balance
                    </p>
                    <p class="mt-1 font-mono text-base font-bold sm:text-lg">
                        {{ formatCurrency(forecastSummary.projected_balance) }}
                    </p>
                    <span
                        class="mt-1 inline-block rounded-full px-2 py-0.5 text-[8px] font-bold"
                        :class="riskClass"
                        >{{ riskLabel }}</span
                    >
                </div>
            </div>

            <!-- Insights grid -->
            <section class="grid gap-3 sm:gap-4 md:grid-cols-2">
                <div
                    v-for="insight in insights"
                    :key="insight.id"
                    class="animate-fade-up flex flex-col rounded-2xl border p-4 sm:rounded-[20px] sm:p-5"
                    :class="severityStyles[insight.severity]"
                >
                    <div class="mb-2 flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-card text-primary ring-1 ring-border/50"
                                :class="severityText[insight.severity]"
                            >
                                <component
                                    :is="typeIcon(insight.type)"
                                    class="h-4 w-4"
                                />
                            </span>
                            <div class="min-w-0">
                                <p
                                    class="font-display text-[12px] leading-snug font-bold text-foreground sm:text-sm"
                                >
                                    {{ insight.title }}
                                </p>
                                <p
                                    class="text-[8px] font-bold tracking-wide text-muted-foreground uppercase"
                                >
                                    {{ insight.type.replace(/_/g, ' ') }}
                                </p>
                            </div>
                        </div>
                        <component
                            :is="severityIcon(insight.severity)"
                            class="mt-1 h-4 w-4 shrink-0"
                            :class="severityText[insight.severity]"
                        />
                    </div>
                    <p
                        class="text-[11px] leading-relaxed text-muted-foreground sm:text-xs"
                    >
                        {{ insight.message }}
                    </p>

                    <!-- Related transactions -->
                    <div
                        v-if="insight.transactions?.length"
                        class="mt-2.5 space-y-1 rounded-xl border border-border/40 bg-card/70 p-2"
                    >
                        <div
                            v-for="tx in insight.transactions"
                            :key="`${tx.type}-${tx.id}`"
                            class="flex items-center justify-between gap-2 text-[10px]"
                        >
                            <span class="truncate text-muted-foreground">
                                {{ tx.category || 'Uncategorized' }} ·
                                {{ tx.date }}
                            </span>
                            <span
                                class="shrink-0 font-mono font-bold text-foreground"
                                >{{ formatCurrency(tx.amount) }}</span
                            >
                        </div>
                    </div>

                    <div
                        class="mt-3 flex items-center justify-between gap-2 border-t border-border/40 pt-2.5"
                    >
                        <span
                            v-if="insight.metric"
                            class="font-mono text-[11px] font-bold text-foreground"
                            >{{ insight.metric }}</span
                        >
                        <span v-else></span>
                        <Link
                            v-if="insight.action_url"
                            :href="insight.action_url"
                            class="inline-flex items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                        >
                            {{ insight.action_label || 'View details' }}
                            <ArrowRight class="h-3 w-3" />
                        </Link>
                    </div>
                </div>
            </section>

            <!-- Empty state -->
            <div
                v-if="!insights.length"
                class="surface-card flex flex-col items-center justify-center px-4 py-10 text-center"
            >
                <span
                    class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-primary/10 text-primary"
                >
                    <Brain class="h-5 w-5" />
                </span>
                <h2 class="text-sm font-bold text-foreground">
                    {{
                        hasHistory
                            ? 'No notable insights yet'
                            : 'No insights yet'
                    }}
                </h2>
                <p
                    class="mt-1 max-w-md text-[11px] leading-relaxed text-muted-foreground"
                >
                    {{
                        hasHistory
                            ? 'Your spending looks steady. Add more transactions or a budget to unlock deeper insights.'
                            : 'Add income and expenses first. Insights appear only when there is real data to explain.'
                    }}
                </p>
                <Link
                    href="/expenses"
                    class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground hover:bg-primary/90"
                >
                    Add expenses
                </Link>
            </div>

            <div class="grid gap-4 md:gap-6 lg:grid-cols-2">
                <!-- Category changes -->
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="rounded-lg bg-primary/10 p-1.5 text-primary"
                            >
                                <TrendingUp class="h-4 w-4" />
                            </span>
                            <div>
                                <h2 class="text-sm font-bold text-foreground">
                                    Category changes
                                </h2>
                                <p class="text-[10px] text-muted-foreground">
                                    This month compared with last month
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/analytics"
                            class="text-[10px] font-semibold text-primary hover:underline"
                            >Analytics →</Link
                        >
                    </div>
                    <div
                        v-if="changeRows.length"
                        class="divide-y divide-border/30"
                    >
                        <div
                            v-for="row in changeRows"
                            :key="row.category"
                            class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-semibold text-foreground"
                                >
                                    {{ row.category }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ formatCurrency(row.previous) }} →
                                    {{ formatCurrency(row.current) }}
                                </p>
                            </div>
                            <span
                                class="inline-flex shrink-0 items-center gap-0.5 rounded-full px-2 py-0.5 text-[9px] font-bold"
                                :class="
                                    row.change > 0
                                        ? 'bg-fin-loss/10 text-fin-loss'
                                        : row.change < 0
                                          ? 'bg-fin-gain/10 text-fin-gain'
                                          : 'bg-muted text-muted-foreground'
                                "
                            >
                                <component
                                    :is="
                                        row.change > 0
                                            ? ArrowUpRight
                                            : ArrowDownRight
                                    "
                                    class="h-2.5 w-2.5"
                                />
                                {{
                                    row.change_percent !== null
                                        ? Math.abs(row.change_percent).toFixed(
                                              1,
                                          ) + '%'
                                        : 'New'
                                }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        No category history to compare yet.
                    </p>
                </div>

                <!-- Top categories -->
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <ReceiptText class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">
                                Where your money goes
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Recorded spending in {{ month.label }}
                            </p>
                        </div>
                    </div>
                    <div v-if="topCategories.length" class="space-y-3">
                        <div
                            v-for="category in topCategories"
                            :key="category.category"
                        >
                            <div
                                class="mb-1 flex items-center justify-between text-[11px]"
                            >
                                <span class="font-semibold text-foreground">{{
                                    category.category
                                }}</span>
                                <span
                                    class="font-mono font-bold text-foreground"
                                >
                                    {{ formatCurrency(category.amount) }}
                                    <span
                                        class="ml-1 font-sans text-[9px] font-medium text-muted-foreground"
                                        >{{ category.percentage }}%</span
                                    >
                                </span>
                            </div>
                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-muted/40"
                            >
                                <div
                                    class="animate-bar-fill h-full origin-left rounded-full bg-primary"
                                    :style="{
                                        width: category.percentage + '%',
                                    }"
                                ></div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        No recorded expenses yet this month.
                    </p>
                </div>
            </div>

            <!-- Goals + Forecast cards -->
            <div class="grid gap-4 md:gap-6 lg:grid-cols-2">
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Target class="h-4 w-4" />
                        </span>
                        <h2 class="text-sm font-bold text-foreground">
                            Savings goals
                        </h2>
                    </div>
                    <div v-if="goals.length" class="space-y-3">
                        <div
                            v-for="goal in goals"
                            :key="goal.id"
                            class="rounded-xl border border-border/40 bg-muted/20 p-3"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <p
                                    class="truncate text-xs font-bold text-foreground"
                                >
                                    {{ goal.name }}
                                </p>
                                <span
                                    class="font-mono text-[10px] font-bold text-primary"
                                    >{{
                                        goal.progress_percent.toFixed(0)
                                    }}%</span
                                >
                            </div>
                            <p
                                class="mt-0.5 font-mono text-[10px] text-muted-foreground"
                            >
                                {{ formatCurrency(goal.current_amount) }} of
                                {{ formatCurrency(goal.target_amount) }}
                            </p>
                            <p
                                v-if="goal.required_monthly != null"
                                class="mt-1 text-[10px] text-muted-foreground"
                            >
                                Needs
                                <span class="font-bold text-foreground">{{
                                    formatCurrency(goal.required_monthly ?? 0)
                                }}</span>
                                / month to meet
                                {{
                                    goal.deadline
                                        ? new Date(
                                              goal.deadline,
                                          ).toLocaleDateString('en-US', {
                                              month: 'short',
                                              day: 'numeric',
                                              year: 'numeric',
                                          })
                                        : 'the deadline'
                                }}.
                            </p>
                            <p
                                v-if="goal.projected_completion"
                                class="mt-0.5 text-[10px] text-muted-foreground"
                            >
                                Projected completion:
                                {{
                                    new Date(
                                        goal.projected_completion ?? '',
                                    ).toLocaleDateString('en-US', {
                                        month: 'short',
                                        day: 'numeric',
                                        year: 'numeric',
                                    })
                                }}
                            </p>
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        No savings goals yet.
                        <Link
                            href="/dashboard"
                            class="font-semibold text-primary hover:underline"
                            >Create one on the dashboard</Link
                        >.
                    </p>
                </div>

                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <CreditCard class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">
                                Cash flow outlook
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Next {{ forecastSummary.days }} days · estimate
                            </p>
                        </div>
                    </div>
                    <div class="space-y-2 text-[11px]">
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Projected balance</span
                            >
                            <span class="font-mono font-bold text-foreground">{{
                                formatCurrency(
                                    forecastSummary.projected_balance,
                                )
                            }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Expected income</span
                            >
                            <span
                                class="font-mono font-semibold text-fin-gain"
                                >{{
                                    formatCurrency(
                                        forecastSummary.expected_income,
                                    )
                                }}</span
                            >
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Expected expenses</span
                            >
                            <span
                                class="font-mono font-semibold text-fin-loss"
                                >{{
                                    formatCurrency(
                                        forecastSummary.expected_expenses,
                                    )
                                }}</span
                            >
                        </div>
                        <div
                            class="flex justify-between border-t border-border/30 pt-2"
                        >
                            <span class="text-muted-foreground"
                                >Lowest projected</span
                            >
                            <span class="font-mono font-bold text-foreground">{{
                                formatCurrency(forecastSummary.lowest_balance)
                            }}</span>
                        </div>
                    </div>
                    <div
                        v-if="forecastSummary.negative_balance_dates.length"
                        class="mt-3 flex items-start gap-2 rounded-xl border border-fin-loss/30 bg-fin-loss/[0.05] p-2.5 text-[10px] leading-snug text-fin-loss"
                    >
                        <BellRing class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                        <span
                            >Possible negative balance on
                            {{
                                new Date(
                                    forecastSummary.negative_balance_dates[0],
                                ).toLocaleDateString('en-US', {
                                    month: 'short',
                                    day: 'numeric',
                                    year: 'numeric',
                                })
                            }}.</span
                        >
                    </div>
                    <Link
                        href="/forecast"
                        class="mt-3 inline-flex items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                        >Open forecast <ArrowRight class="h-3 w-3"
                    /></Link>
                </div>
            </div>

            <!-- Copilot CTA -->
            <div
                class="surface-card flex flex-col items-start justify-between gap-3 p-4 sm:flex-row sm:items-center sm:p-5"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Bot class="h-5 w-5" />
                    </span>
                    <div>
                        <h2 class="text-sm font-bold text-foreground">
                            Have a question about these numbers?
                        </h2>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            {{
                                aiEnabled
                                    ? 'Ask the AI Financial Copilot. It only sees the financial context needed for your question.'
                                    : 'Ask the Copilot. It runs local verified calculations until an AI provider key is added.'
                            }}
                        </p>
                    </div>
                </div>
                <Link
                    href="/copilot"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground hover:bg-primary/90"
                >
                    <Sparkles class="h-3.5 w-3.5" />
                    Open Copilot
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
