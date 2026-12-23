<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Chart as ChartJS, registerables } from 'chart.js';
import {
    AlertTriangle,
    ArrowDownRight,
    ArrowRight,
    ArrowUpRight,
    CalendarClock,
    CreditCard,
    Info,
    ShieldCheck,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { Line as LineChart } from 'vue-chartjs';
import PageHeader from '@/components/PageHeader.vue';
import SectionTabs from '@/components/SectionTabs.vue';
import { useChartDefaults } from '@/composables/useChartDefaults';
import AppLayout from '@/layouts/AppLayout.vue';
import { insightTabs } from '@/lib/sectionTabs';
import type { BreadcrumbItem } from '@/types';
import { currencySymbol, formatCurrency } from '@/utils/currency';
import { formatDateOnly } from '@/utils/date';

ChartJS.register(...registerables);

interface Forecast {
    days: number;
    as_of: string;
    starting_balance: number;
    projected_balance: number;
    expected_income: number;
    expected_expenses: number;
    fixed_expenses: number;
    variable_expenses: number;
    lowest_balance: number;
    lowest_balance_date: string;
    negative_balance_dates: string[];
    risk: 'low' | 'medium' | 'high';
    has_sufficient_data: boolean;
    confidence?: 'low' | 'medium' | 'high';
    confidence_label?: string;
    uses_payday_schedules?: boolean;
    missing_rates?: string[];
    daily_variable_spend: number;
    upcoming_obligations: { name: string; amount: number; date: string }[];
    series: {
        date: string;
        label: string;
        balance: number;
        projected: boolean;
    }[];
    assumptions: string[];
}

interface DebtStrategy {
    months: number;
    duration_label: string;
    total_interest: number;
    total_paid: number;
    order: string[];
}

interface Props {
    forecast: Forecast;
    days: number;
    periods: number[];
    debt: {
        has_debts: boolean;
        snowball: DebtStrategy | null;
        avalanche: DebtStrategy | null;
        recommendation: string | null;
        estimated_interest_saved?: number;
    };
    extraPayment: number;
    payday?: {
        has_schedule: boolean;
        next_payday: string | null;
        days_until: number | null;
        expected_income: number;
        safe_to_spend_per_day: number | null;
        source: string;
    };
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Forecast', href: '/forecast' },
];

const { chartColors, themeColors, isDark } = useChartDefaults();

const setPeriod = (period: number) => {
    if (period === props.days) return;
    router.get(
        '/forecast',
        { days: period, extra: props.extraPayment || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const extraInput = ref(props.extraPayment);
const applyExtra = () => {
    const value = Math.max(0, Number(extraInput.value) || 0);
    router.get(
        '/forecast',
        { days: props.days, extra: value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const riskLabel = computed(() => {
    if (props.forecast.risk === 'high') return 'High risk';
    if (props.forecast.risk === 'medium') return 'Watch closely';
    return 'Stable';
});

const riskClass = computed(() => {
    if (props.forecast.risk === 'high') {
        return 'bg-fin-loss/12 text-fin-loss';
    }
    if (props.forecast.risk === 'medium') {
        return 'bg-primary/12 text-primary';
    }
    return 'bg-fin-gain/12 text-fin-gain';
});

const chartData = computed(() => ({
    labels: props.forecast.series.map((point) => point.label),
    datasets: [
        {
            label: 'Projected balance',
            data: props.forecast.series.map((point) => point.balance),
            borderColor: chartColors.teal,
            backgroundColor: chartColors.tealMuted,
            borderWidth: 2.5,
            tension: 0.35,
            fill: true,
            pointRadius: 0,
            pointHoverRadius: 5,
            pointBackgroundColor: chartColors.teal,
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
        },
        {
            label: 'Current balance',
            data: props.forecast.series.map(
                () => props.forecast.starting_balance,
            ),
            borderColor: themeColors.value.grid,
            borderDash: [4, 4],
            borderWidth: 1.5,
            pointRadius: 0,
            fill: false,
        },
    ],
}));

const chartOptions = computed(() => {
    const tc = themeColors.value;
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index' as const, intersect: false },
        plugins: {
            legend: {
                display: true,
                position: 'bottom' as const,
                labels: {
                    usePointStyle: true,
                    padding: 14,
                    font: { size: 11, weight: 'bold' as const },
                    color: tc.text,
                },
            },
            tooltip: {
                backgroundColor: tc.tooltipBg,
                titleColor: tc.tooltipText,
                bodyColor: tc.tooltipText,
                borderColor: isDark.value ? '#262626' : '#e5e5e5',
                borderWidth: 1,
                cornerRadius: 8,
                padding: 10,
                callbacks: {
                    label: (context: {
                        dataset: { label?: string };
                        parsed: { y: number | null };
                    }) =>
                        `${context.dataset.label}: ${formatCurrency(Number(context.parsed.y ?? 0))}`,
                },
            },
        },
        scales: {
            y: {
                ticks: {
                    color: tc.text,
                    callback: (value: string | number) =>
                        `${currencySymbol()}${Number(value).toLocaleString('en-US', { maximumFractionDigits: 0 })}`,
                },
                grid: { color: tc.grid, drawBorder: false },
            },
            x: {
                ticks: {
                    color: tc.text,
                    maxTicksLimit: 8,
                    maxRotation: 0,
                },
                grid: { display: false },
            },
        },
        animation: { duration: 800, easing: 'easeInOutQuart' as const },
    };
});

const formatDay = (date: string) => formatDateOnly(date);
</script>

<template>
    <Head title="Cash Flow Forecast" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="px-4 pt-4 sm:px-8 sm:pt-6">
            <SectionTabs :tabs="insightTabs" />
        </div>

        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <PageHeader
                eyebrow="Predictive Cash Flow"
                title="Cash Flow"
                accent="Forecast"
                :icon="TrendingUp"
            >
                See what your balance may look like in the coming days. These
                are estimates based on your recorded data, not guarantees.
                <template #actions>
                    <div
                        class="inline-flex items-center gap-0.5 rounded-xl border border-border/50 bg-card p-1"
                        role="group"
                        aria-label="Forecast period"
                    >
                        <button
                            v-for="period in periods"
                            :key="period"
                            type="button"
                            class="rounded-lg px-2.5 py-1.5 text-[10px] font-bold transition-colors"
                            :class="
                                days === period
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                            "
                            :aria-pressed="days === period"
                            @click="setPeriod(period)"
                        >
                            {{ period }}d
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Summary cards -->
            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Current balance
                    </p>
                    <p class="mt-1 font-mono text-base font-bold sm:text-lg">
                        {{ formatCurrency(forecast.starting_balance) }}
                    </p>
                    <p class="mt-0.5 text-[9px] text-muted-foreground">
                        Recorded wallet balance today
                    </p>
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Projected in {{ forecast.days }} days
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-bold sm:text-lg"
                        :class="
                            forecast.projected_balance >= 0
                                ? 'text-fin-gain'
                                : 'text-fin-loss'
                        "
                    >
                        {{ formatCurrency(forecast.projected_balance) }}
                    </p>
                    <span
                        class="mt-1 inline-block rounded-full px-2 py-0.5 text-[8px] font-bold"
                        :class="riskClass"
                        >{{ riskLabel }}</span
                    >
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Expected income
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-bold text-fin-gain sm:text-lg"
                    >
                        {{ formatCurrency(forecast.expected_income) }}
                    </p>
                    <p class="mt-0.5 text-[9px] text-muted-foreground">
                        Scheduled recurring income
                    </p>
                </div>
                <div class="surface-card premium-hover p-3.5 sm:p-4">
                    <p
                        class="font-sans text-[9px] font-semibold text-muted-foreground"
                    >
                        Expected expenses
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-bold text-fin-loss sm:text-lg"
                    >
                        {{ formatCurrency(forecast.expected_expenses) }}
                    </p>
                    <p class="mt-0.5 text-[9px] text-muted-foreground">
                        Bills {{ formatCurrency(forecast.fixed_expenses) }} +
                        variable
                        {{ formatCurrency(forecast.variable_expenses) }}
                    </p>
                    <p class="text-[9px] text-muted-foreground">
                        About
                        {{ formatCurrency(forecast.daily_variable_spend) }}/day
                    </p>
                </div>
            </div>

            <!-- Payday snapshot -->
            <div
                v-if="payday"
                class="surface-card flex flex-col gap-3 rounded-2xl p-3.5 sm:flex-row sm:items-center sm:justify-between sm:p-4"
            >
                <div class="flex items-center gap-2">
                    <span class="rounded-lg bg-primary/10 p-1.5 text-primary">
                        <CalendarClock class="h-4 w-4" />
                    </span>
                    <div>
                        <p class="text-[11px] font-bold text-foreground">
                            <template v-if="payday.has_schedule">
                                Safe to spend
                                {{
                                    payday.safe_to_spend_per_day !== null
                                        ? formatCurrency(
                                              payday.safe_to_spend_per_day,
                                          )
                                        : '—'
                                }}
                                / day until
                                {{
                                    payday.next_payday
                                        ? formatDay(payday.next_payday)
                                        : 'payday'
                                }}
                            </template>
                            <template v-else>
                                Payday schedule not set
                            </template>
                        </p>
                        <p class="text-[10px] text-muted-foreground">
                            <template v-if="payday.has_schedule">
                                Expected payday income
                                {{ formatCurrency(payday.expected_income) }} ·
                                {{ payday.days_until }} day{{
                                    payday.days_until === 1 ? '' : 's'
                                }}
                                away
                            </template>
                            <template v-else>
                                Add a payday schedule for payday-aware safe
                                spending.
                            </template>
                        </p>
                    </div>
                </div>
                <Link
                    href="/payday"
                    class="inline-flex shrink-0 items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                >
                    Payday Intelligence <ArrowRight class="h-3 w-3" />
                </Link>
            </div>

            <!-- Data limitation banner -->
            <div
                v-if="!forecast.has_sufficient_data"
                class="flex items-start gap-2 rounded-2xl border border-primary/25 bg-primary/[0.04] p-3 text-[11px] leading-relaxed text-foreground"
                role="status"
            >
                <Info class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                <span>
                    There is not enough spending history to make a precise
                    projection yet. Add more transactions for a more reliable
                    forecast.
                </span>
            </div>

            <!-- Negative balance alert -->
            <div
                v-if="forecast.negative_balance_dates.length"
                class="flex items-start gap-2 rounded-2xl border border-fin-loss/30 bg-fin-loss/[0.05] p-3.5 text-[11px] leading-relaxed text-fin-loss"
                role="alert"
            >
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                <div>
                    <p class="font-bold">
                        Possible negative balance on
                        {{ formatDay(forecast.negative_balance_dates[0]) }}
                    </p>
                    <p class="mt-0.5 text-foreground/80">
                        Based on your current recurring bills and spending
                        pattern, your balance may drop below
                        {{ formatCurrency(0) }}. Lowest projected balance is
                        {{ formatCurrency(forecast.lowest_balance) }} on
                        {{ formatDay(forecast.lowest_balance_date) }}.
                    </p>
                </div>
            </div>

            <!-- Chart -->
            <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                <div class="mb-1 flex items-center justify-between gap-2">
                    <div>
                        <h2
                            class="font-display text-sm font-bold text-foreground"
                        >
                            Projected balance
                        </h2>
                        <p class="text-[10px] text-muted-foreground">
                            Solid line: estimate · dashed line: current balance
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-muted/50 px-2 py-0.5 text-[9px] font-semibold text-muted-foreground"
                    >
                        {{ forecast.confidence_label ?? 'Estimate' }}
                    </span>
                </div>
                <div class="relative mt-4 h-64 w-full sm:h-80">
                    <LineChart
                        :key="JSON.stringify(chartData)"
                        :data="chartData"
                        :options="chartOptions"
                        class="h-full w-full"
                    />
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">
                            Lowest projected balance
                        </p>
                        <p class="font-mono text-sm font-bold text-foreground">
                            {{ formatCurrency(forecast.lowest_balance) }}
                        </p>
                        <p class="text-[9px] text-muted-foreground">
                            {{ formatDay(forecast.lowest_balance_date) }}
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">
                            Forecast start
                        </p>
                        <p class="font-mono text-sm font-bold text-foreground">
                            {{ formatDay(forecast.as_of) }}
                        </p>
                        <p class="text-[9px] text-muted-foreground">
                            Based on today's balance
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid gap-4 md:gap-6 lg:grid-cols-2">
                <!-- Upcoming obligations -->
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <CalendarClock class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">
                                Upcoming obligations
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Scheduled recurring bills in the next
                                {{ forecast.days }} days
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="forecast.upcoming_obligations.length"
                        class="divide-y divide-border/30"
                    >
                        <div
                            v-for="(
                                item, index
                            ) in forecast.upcoming_obligations"
                            :key="`${item.name}-${item.date}-${index}`"
                            class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-semibold text-foreground"
                                >
                                    {{ item.name }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ formatDay(item.date) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 font-mono text-[11px] font-bold text-foreground"
                                >{{ formatCurrency(item.amount) }}</span
                            >
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        No recurring bills due in this period.
                    </p>
                </div>

                <!-- Assumptions -->
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Info class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">
                                How this is calculated
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Transparent assumptions
                            </p>
                        </div>
                    </div>
                    <ul class="space-y-2">
                        <li
                            v-for="assumption in forecast.assumptions"
                            :key="assumption"
                            class="flex items-start gap-2 text-[11px] leading-relaxed text-muted-foreground"
                        >
                            <span
                                class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"
                            ></span>
                            {{ assumption }}
                        </li>
                    </ul>
                    <p
                        class="mt-3 rounded-xl border border-border/40 bg-muted/20 p-2.5 text-[10px] leading-relaxed text-muted-foreground"
                    >
                        Projections are estimates only and are not guaranteed
                        outcomes. They do not include one-time transactions you
                        have not recorded yet.
                    </p>
                </div>
            </div>

            <!-- Debt payoff intelligence -->
            <div
                v-if="debt.has_debts"
                class="surface-card p-4 sm:rounded-[20px] sm:p-5"
            >
                <div
                    class="mb-3 flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <CreditCard class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">
                                Debt payoff comparison
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Snowball vs avalanche · estimates based on
                                recorded liabilities
                            </p>
                        </div>
                    </div>
                    <form
                        class="flex items-center gap-1.5"
                        @submit.prevent="applyExtra"
                    >
                        <label
                            for="extra-payment"
                            class="text-[10px] font-semibold text-muted-foreground"
                            >Extra / month</label
                        >
                        <input
                            id="extra-payment"
                            v-model.number="extraInput"
                            type="number"
                            min="0"
                            step="100"
                            class="w-24 rounded-lg border border-border/70 bg-card px-2 py-1.5 text-[11px] focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <button
                            type="submit"
                            class="rounded-lg bg-primary px-2.5 py-1.5 text-[10px] font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            Apply
                        </button>
                    </form>
                </div>

                <div class="grid gap-3 sm:gap-4 md:grid-cols-2">
                    <div
                        v-for="strategy in [
                            {
                                key: 'snowball',
                                title: 'Snowball',
                                subtitle: 'Smallest balance first',
                                data: debt.snowball,
                            },
                            {
                                key: 'avalanche',
                                title: 'Avalanche',
                                subtitle: 'Highest interest first',
                                data: debt.avalanche,
                            },
                        ]"
                        :key="strategy.key"
                        class="rounded-xl border p-3.5"
                        :class="
                            debt.recommendation === strategy.key
                                ? 'border-primary/40 bg-primary/[0.04]'
                                : 'border-border/40 bg-muted/20'
                        "
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-foreground">
                                    {{ strategy.title }}
                                    <span
                                        v-if="
                                            debt.recommendation === strategy.key
                                        "
                                        class="ml-1 rounded-full bg-primary/10 px-1.5 py-0.5 text-[8px] font-bold text-primary"
                                        >Recommended</span
                                    >
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ strategy.subtitle }}
                                </p>
                            </div>
                            <component
                                :is="
                                    strategy.key === 'avalanche'
                                        ? ArrowDownRight
                                        : ArrowUpRight
                                "
                                class="h-4 w-4 text-primary"
                            />
                        </div>
                        <div
                            v-if="strategy.data"
                            class="mt-3 grid grid-cols-2 gap-2 text-[10px]"
                        >
                            <div>
                                <p class="text-muted-foreground">
                                    Time to pay off
                                </p>
                                <p
                                    class="font-mono text-sm font-bold text-foreground"
                                >
                                    {{ strategy.data.duration_label }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">
                                    Total interest
                                </p>
                                <p
                                    class="font-mono text-sm font-bold text-foreground"
                                >
                                    {{
                                        formatCurrency(
                                            strategy.data.total_interest,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                        <p
                            v-if="strategy.data?.order?.length"
                            class="mt-2 text-[10px] text-muted-foreground"
                        >
                            Order: {{ strategy.data.order.join(' → ') }}
                        </p>
                    </div>
                </div>
                <p
                    v-if="
                        debt.recommendation === 'avalanche' &&
                        debt.estimated_interest_saved
                    "
                    class="mt-3 flex items-center gap-1.5 text-[10px] font-semibold text-primary"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    Avalanche saves about
                    {{ formatCurrency(debt.estimated_interest_saved) }} in
                    interest compared with snowball.
                </p>
            </div>

            <div class="px-1 text-center">
                <Link
                    href="/simulator"
                    class="inline-flex items-center gap-1 text-[10px] font-semibold text-primary hover:underline"
                    >Test a decision in the What-If Simulator
                    <ArrowRight class="h-3 w-3"
                /></Link>
            </div>
        </div>
    </AppLayout>
</template>
