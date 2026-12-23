<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Chart as ChartJS, registerables } from 'chart.js';
import {
    AlertTriangle,
    Calculator,
    FlaskConical,
    RotateCcw,
    Sparkles,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import { Line as LineChart } from 'vue-chartjs';
import PageHeader from '@/components/PageHeader.vue';
import SectionTabs from '@/components/SectionTabs.vue';
import { useChartDefaults } from '@/composables/useChartDefaults';
import AppLayout from '@/layouts/AppLayout.vue';
import { insightTabs } from '@/lib/sectionTabs';
import type { BreadcrumbItem } from '@/types';
import { currencySymbol, formatCurrency } from '@/utils/currency';

ChartJS.register(...registerables);

interface SimulationInputs {
    months: number;
    monthly_savings: number;
    income_change_percent: number;
    expense_change_percent: number;
    one_time_purchase: number;
    extra_debt_payment: number;
    category_cut: number;
    category_cut_category: string;
}

interface SeriesPoint {
    month: number;
    label: string;
    balance: number;
}

interface Props {
    inputs: SimulationInputs;
    categories: string[];
    baseline: {
        balance: number;
        monthly_income: number;
        monthly_expenses: number;
        month: string;
        has_history: boolean;
    };
    currency?: { code: string; symbol: string; decimals: number };
    simulation: {
        inputs: SimulationInputs;
        series: SeriesPoint[];
        baseline_series: SeriesPoint[];
        summary: {
            starting_balance: number;
            baseline_final_balance: number;
            scenario_final_balance: number;
            difference: number;
            total_months: number;
            negative_months: number;
            lowest_balance: number;
            monthly_income: number;
            monthly_expenses: number;
            one_time_purchase: number;
            extra_debt_payment: number;
            category_cut: number;
            category_cut_category: string | null;
        };
        assumptions: string[];
        is_simulation: boolean;
    };
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Simulator', href: '/simulator' },
];

const { chartColors, themeColors, isDark } = useChartDefaults();

const processing = ref(false);

const form = reactive<SimulationInputs>({ ...props.inputs });

watch(
    () => props.inputs,
    (next) => Object.assign(form, next),
    { deep: true },
);

const submit = () => {
    router.post(
        '/simulator',
        { ...form },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                processing.value = true;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const applyPreset = (preset: Partial<SimulationInputs>) => {
    Object.assign(form, {
        months: 12,
        monthly_savings: 0,
        income_change_percent: 0,
        expense_change_percent: 0,
        one_time_purchase: 0,
        extra_debt_payment: 0,
        category_cut: 0,
        category_cut_category: '',
        ...preset,
    });
    submit();
};

const reset = () => {
    applyPreset({});
};

const summary = computed(() => props.simulation.summary);

const chartData = computed(() => ({
    labels: props.simulation.series.map((point) => point.label),
    datasets: [
        {
            label: 'Without changes (baseline)',
            data: props.simulation.baseline_series.map(
                (point) => point.balance,
            ),
            borderColor: themeColors.value.grid,
            borderDash: [4, 4],
            borderWidth: 1.5,
            tension: 0.3,
            pointRadius: 0,
            fill: false,
        },
        {
            label: 'Your scenario',
            data: props.simulation.series.map((point) => point.balance),
            borderColor: chartColors.teal,
            backgroundColor: chartColors.tealMuted,
            borderWidth: 2.5,
            tension: 0.35,
            pointRadius: 0,
            pointHoverRadius: 5,
            fill: true,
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
                ticks: { color: tc.text, maxTicksLimit: 8, maxRotation: 0 },
                grid: { display: false },
            },
        },
        animation: { duration: 700, easing: 'easeInOutQuart' as const },
    };
});

const numberFields: {
    key: keyof SimulationInputs;
    label: string;
    hint: string;
    step?: number;
}[] = [
    {
        key: 'monthly_savings',
        label: 'Monthly savings',
        hint: 'Move this amount into savings each month',
        step: 100,
    },
    {
        key: 'income_change_percent',
        label: 'Income change (%)',
        hint: 'Use a negative value for lower income',
        step: 1,
    },
    {
        key: 'expense_change_percent',
        label: 'Expense change (%)',
        hint: 'Use a negative value for lower expenses',
        step: 1,
    },
    {
        key: 'one_time_purchase',
        label: 'One-time purchase',
        hint: 'Deducted once in month 1',
        step: 100,
    },
    {
        key: 'extra_debt_payment',
        label: 'Extra debt payment / month',
        hint: 'Paid toward debt each month',
        step: 100,
    },
    {
        key: 'category_cut',
        label: 'Monthly category cut',
        hint: 'Lower spending in one category each month',
        step: 100,
    },
];
</script>

<template>
    <Head title="What-If Simulator" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="px-4 pt-4 sm:px-8 sm:pt-6">
            <SectionTabs :tabs="insightTabs" />
        </div>

        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <PageHeader
                eyebrow="Financial Planning"
                title="What-If"
                accent="Simulator"
                :icon="FlaskConical"
            >
                Test a financial decision before you make it. Simulations never
                change your recorded balances or transactions.
                <template #actions>
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-primary/10 px-2.5 py-1 text-[10px] font-bold text-primary"
                    >
                        <Sparkles class="h-3 w-3" />
                        Hypothetical only
                    </span>
                </template>
            </PageHeader>

            <!-- Presets -->
            <div class="scrollbar-hide flex gap-2 overflow-x-auto pb-1">
                <button
                    type="button"
                    class="shrink-0 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    @click="applyPreset({ monthly_savings: 3000 })"
                >
                    Save {{ formatCurrency(3000) }} / month
                </button>
                <button
                    type="button"
                    class="shrink-0 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    @click="applyPreset({ income_change_percent: 10 })"
                >
                    Income +10%
                </button>
                <button
                    type="button"
                    class="shrink-0 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    @click="applyPreset({ expense_change_percent: 15 })"
                >
                    Expenses +15%
                </button>
                <button
                    type="button"
                    class="shrink-0 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    @click="applyPreset({ one_time_purchase: 45000 })"
                >
                    Buy {{ formatCurrency(45000) }} laptop
                </button>
                <button
                    type="button"
                    class="shrink-0 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    @click="applyPreset({ extra_debt_payment: 2000 })"
                >
                    Extra {{ formatCurrency(2000) }} to debt
                </button>
            </div>

            <div class="grid gap-4 md:gap-6 lg:grid-cols-[360px_1fr]">
                <!-- Form -->
                <form
                    class="surface-card h-fit p-4 sm:rounded-[20px] sm:p-5"
                    @submit.prevent="submit"
                >
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Calculator class="h-4 w-4" />
                        </span>
                        <h2 class="text-sm font-bold text-foreground">
                            Assumptions
                        </h2>
                    </div>

                    <div class="space-y-2.5">
                        <div v-for="field in numberFields" :key="field.key">
                            <label
                                :for="`sim-${field.key}`"
                                class="block text-[10px] font-bold text-foreground"
                                >{{ field.label }}</label
                            >
                            <input
                                :id="`sim-${field.key}`"
                                v-model.number="form[field.key]"
                                type="number"
                                :step="field.step ?? 1"
                                class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                            />
                            <p class="mt-0.5 text-[9px] text-muted-foreground">
                                {{ field.hint }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="sim-category"
                                class="block text-[10px] font-bold text-foreground"
                                >Category to cut</label
                            >
                            <select
                                id="sim-category"
                                v-model="form.category_cut_category"
                                class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                            >
                                <option value="">Any category</option>
                                <option
                                    v-for="category in categories"
                                    :key="category"
                                    :value="category"
                                >
                                    {{ category }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label
                                for="sim-months"
                                class="flex items-center justify-between text-[10px] font-bold text-foreground"
                            >
                                <span>Simulation period</span>
                                <span class="font-mono text-primary"
                                    >{{ form.months }} months</span
                                >
                            </label>
                            <input
                                id="sim-months"
                                v-model.number="form.months"
                                type="range"
                                min="1"
                                max="60"
                                step="1"
                                class="mt-2 w-full accent-[var(--primary)]"
                            />
                        </div>
                    </div>

                    <div class="mt-4 flex items-center gap-2">
                        <button
                            type="submit"
                            :disabled="processing"
                            class="flex-1 rounded-xl bg-primary px-4 py-2.5 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98] disabled:opacity-60"
                        >
                            {{ processing ? 'Simulating…' : 'Run simulation' }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-xl border border-border/60 bg-card px-3 py-2.5 text-xs font-bold text-muted-foreground transition-colors hover:text-foreground"
                            aria-label="Reset simulation"
                            @click="reset"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div
                        class="mt-4 rounded-xl border border-border/40 bg-muted/20 p-3 text-[10px] leading-relaxed text-muted-foreground"
                    >
                        <p class="font-bold text-foreground">
                            Real baseline · {{ baseline.month }}
                        </p>
                        <p class="mt-1">
                            Starting balance:
                            <span class="font-mono font-bold text-foreground">{{
                                formatCurrency(baseline.balance)
                            }}</span>
                        </p>
                        <p>
                            Monthly income:
                            <span class="font-mono font-bold text-foreground">{{
                                formatCurrency(baseline.monthly_income)
                            }}</span>
                        </p>
                        <p>
                            Monthly expenses:
                            <span class="font-mono font-bold text-foreground">{{
                                formatCurrency(baseline.monthly_expenses)
                            }}</span>
                        </p>
                        <p
                            v-if="!baseline.has_history"
                            class="mt-2 text-primary"
                        >
                            Add transactions for more realistic results.
                        </p>
                    </div>
                </form>

                <!-- Results -->
                <div class="flex flex-col gap-4 md:gap-6">
                    <div class="grid grid-cols-2 gap-3 sm:gap-4">
                        <div class="surface-card premium-hover p-3.5 sm:p-4">
                            <p
                                class="text-[9px] font-semibold text-muted-foreground"
                            >
                                Scenario after {{ summary.total_months }} months
                            </p>
                            <p
                                class="mt-1 font-mono text-base font-bold sm:text-lg"
                                :class="
                                    summary.scenario_final_balance >= 0
                                        ? 'text-fin-gain'
                                        : 'text-fin-loss'
                                "
                            >
                                {{
                                    formatCurrency(
                                        summary.scenario_final_balance,
                                    )
                                }}
                            </p>
                            <p
                                class="mt-0.5 inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-[9px] font-bold"
                                :class="
                                    summary.difference >= 0
                                        ? 'bg-fin-gain/10 text-fin-gain'
                                        : 'bg-fin-loss/10 text-fin-loss'
                                "
                            >
                                {{ summary.difference >= 0 ? '+' : ''
                                }}{{ formatCurrency(summary.difference) }} vs
                                baseline
                            </p>
                        </div>
                        <div class="surface-card premium-hover p-3.5 sm:p-4">
                            <p
                                class="text-[9px] font-semibold text-muted-foreground"
                            >
                                Baseline after {{ summary.total_months }} months
                            </p>
                            <p
                                class="mt-1 font-mono text-base font-bold sm:text-lg"
                            >
                                {{
                                    formatCurrency(
                                        summary.baseline_final_balance,
                                    )
                                }}
                            </p>
                            <p class="mt-0.5 text-[9px] text-muted-foreground">
                                Starting from
                                {{ formatCurrency(summary.starting_balance) }}
                            </p>
                        </div>
                        <div class="surface-card premium-hover p-3.5 sm:p-4">
                            <p
                                class="text-[9px] font-semibold text-muted-foreground"
                            >
                                Scenario monthly cash flow
                            </p>
                            <p
                                class="mt-1 font-mono text-sm font-bold text-foreground"
                            >
                                +{{ formatCurrency(summary.monthly_income) }} in
                            </p>
                            <p
                                class="font-mono text-sm font-bold text-foreground"
                            >
                                -{{ formatCurrency(summary.monthly_expenses) }}
                                out
                            </p>
                        </div>
                        <div class="surface-card premium-hover p-3.5 sm:p-4">
                            <p
                                class="text-[9px] font-semibold text-muted-foreground"
                            >
                                Lowest balance in scenario
                            </p>
                            <p
                                class="mt-1 font-mono text-base font-bold sm:text-lg"
                                :class="
                                    summary.lowest_balance >= 0
                                        ? 'text-foreground'
                                        : 'text-fin-loss'
                                "
                            >
                                {{ formatCurrency(summary.lowest_balance) }}
                            </p>
                            <p
                                v-if="summary.negative_months > 0"
                                class="mt-0.5 text-[9px] font-semibold text-fin-loss"
                            >
                                Below {{ formatCurrency(0) }} in
                                {{ summary.negative_months }} month{{
                                    summary.negative_months === 1 ? '' : 's'
                                }}
                            </p>
                            <p
                                v-else
                                class="mt-0.5 text-[9px] text-muted-foreground"
                            >
                                Stays at or above {{ formatCurrency(0) }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="summary.negative_months > 0"
                        class="flex items-start gap-2 rounded-2xl border border-fin-loss/30 bg-fin-loss/[0.05] p-3.5 text-[11px] leading-relaxed text-fin-loss"
                        role="alert"
                    >
                        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                        <span
                            >This scenario drops below
                            {{ formatCurrency(0) }} in
                            {{ summary.negative_months }} month{{
                                summary.negative_months === 1 ? '' : 's'
                            }}. Consider lowering the purchase or raising
                            monthly savings.</span
                        >
                    </div>

                    <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                        <div class="mb-1 flex items-center gap-2">
                            <TrendingUp class="h-4 w-4 text-primary" />
                            <h2 class="text-sm font-bold text-foreground">
                                Projected balance path
                            </h2>
                        </div>
                        <p class="text-[10px] text-muted-foreground">
                            Scenario compared with keeping your current pattern
                            · hypothetical estimate
                        </p>
                        <div class="relative mt-4 h-64 w-full sm:h-80">
                            <LineChart
                                :key="JSON.stringify(chartData)"
                                :data="chartData"
                                :options="chartOptions"
                                class="h-full w-full"
                            />
                        </div>
                    </div>

                    <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                        <h2 class="text-sm font-bold text-foreground">
                            Simulation notes
                        </h2>
                        <ul class="mt-2 space-y-1.5">
                            <li
                                v-for="assumption in simulation.assumptions"
                                :key="assumption"
                                class="flex items-start gap-2 text-[10px] leading-relaxed text-muted-foreground"
                            >
                                <span
                                    class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"
                                ></span>
                                {{ assumption }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="px-1 text-center">
                <Link
                    href="/copilot"
                    class="inline-flex items-center gap-1 text-[10px] font-semibold text-primary hover:underline"
                    >Ask the Copilot to explain this scenario →</Link
                >
            </div>
        </div>
    </AppLayout>
</template>
