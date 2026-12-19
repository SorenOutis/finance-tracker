<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import { Chart as ChartJS, registerables } from 'chart.js';
import {
    Calendar,
    TrendingUp,
    TrendingDown,
    DollarSign,
    ArrowUpRight,
    ArrowDownRight,
} from 'lucide-vue-next';
import { computed, onMounted } from 'vue';
import { Bar as BarChart } from 'vue-chartjs';
import OnboardingTour from '@/components/OnboardingTour.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useChartDefaults } from '@/composables/useChartDefaults';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import AppLayout from '@/layouts/AppLayout.vue';
import { yearly } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

ChartJS.register(...registerables);

interface Stat {
    label: string;
    value: number;
}

interface MonthlyDataItem {
    month: string;
    income: number;
    expenses: number;
    net: number;
}

interface Props {
    yearlyStats: Stat[];
    monthlyData: MonthlyDataItem[];
    currentYear: number;
}

const props = defineProps<Props>();

const { isLoading } = usePageLoading(500);

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Yearly',
        href: yearly(),
    },
];

const { chartColors, barChartOptions } = useChartDefaults();

const getStatIcon = (label: string) => {
    switch (label.toLowerCase()) {
        case 'year income':
            return TrendingUp;
        case 'year expenses':
            return TrendingDown;
        case 'year net':
            return DollarSign;
        default:
            return DollarSign;
    }
};

const getStatTint = (label: string, value: number) => {
    switch (label.toLowerCase()) {
        case 'year income':
            return 'stat-tint-income';
        case 'year expenses':
            return 'stat-tint-expense';
        case 'year net':
            return value >= 0 ? 'stat-tint-positive' : 'stat-tint-negative';
        default:
            return '';
    }
};

const getStatColorClass = (label: string, value: number) => {
    if (label.toLowerCase() === 'year net') {
        return value >= 0 ? 'text-fin-gain' : 'text-fin-loss';
    }
    return 'text-foreground';
};

const displayStats = computed(() =>
    props.yearlyStats.map((stat) => ({
        label: stat.label,
        value: formatCurrency(stat.value),
        rawValue: stat.value,
        icon: getStatIcon(stat.label),
        tint: getStatTint(stat.label, stat.value),
        colorClass: getStatColorClass(stat.label, stat.value),
    })),
);

// Best/worst performing months
const bestMonth = computed(() => {
    const withData = props.monthlyData.filter(
        (m) => m.income > 0 || m.expenses > 0,
    );
    if (withData.length === 0) return null;
    return withData.reduce(
        (best, m) => (m.net > best.net ? m : best),
        withData[0],
    );
});

const worstMonth = computed(() => {
    const withData = props.monthlyData.filter(
        (m) => m.income > 0 || m.expenses > 0,
    );
    if (withData.length === 0) return null;
    return withData.reduce(
        (worst, m) => (m.net < worst.net ? m : worst),
        withData[0],
    );
});

// Monthly chart data
const monthlyChart = computed(() => {
    return {
        labels: props.monthlyData.map((m) => m.month.substring(0, 3)),
        datasets: [
            {
                label: 'Income',
                data: props.monthlyData.map((m) => m.income),
                backgroundColor: chartColors.gain,
                borderRadius: 4,
                borderSkipped: false,
            },
            {
                label: 'Expenses',
                data: props.monthlyData.map((m) => m.expenses),
                backgroundColor: chartColors.loss,
                borderRadius: 4,
                borderSkipped: false,
            },
        ],
    };
});

// Max value for the bar scale in table
const maxAmount = computed(() => {
    let max = 0;
    for (const m of props.monthlyData) {
        max = Math.max(max, m.income, m.expenses);
    }
    return max || 1;
});

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-yearly', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Yearly Overview',
        description:
            'View your complete annual financial summary with income, expenses, and net totals.',
        targetSelector: '.tour-yearly-hero',
    },
    {
        title: 'Monthly Comparison',
        description:
            'Compare income vs expenses across all months with an interactive bar chart.',
        targetSelector: '.tour-yearly-chart',
    },
    {
        title: 'Monthly Breakdown',
        description:
            'Dive into detailed month-by-month data with income, expenses, and net for each period.',
    },
]);

onMounted(() => {
    if (!seenTour.value && !(page.props.auth?.user as any)?.is_onboarded) {
        setTimeout(() => {
            tour.showOnboarding.value = true;
            setTimeout(tour.updateTooltipPosition, 300);
        }, 500);
    }
});
</script>

<template>
    <Head title="Yearly" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <div
                class="flex h-full flex-1 animate-pulse flex-col gap-5 p-4 pb-24 sm:p-8 md:gap-8 md:pb-8"
            >
                <div
                    class="rounded-[24px] border border-border/50 bg-card p-4 sm:p-5"
                >
                    <div
                        class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                    >
                        <div class="flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <Skeleton class="h-6 w-6 rounded-lg" />
                                <Skeleton class="h-3 w-20" />
                            </div>
                            <Skeleton class="mb-2 h-7 w-48" />
                            <Skeleton class="h-4 w-72" />
                        </div>
                    </div>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div
                        class="flex items-center gap-4 rounded-[20px] border border-border/40 bg-card p-4 lg:p-5"
                    >
                        <Skeleton class="h-10 w-10 shrink-0 rounded-xl" />
                        <div>
                            <Skeleton class="mb-1 h-3 w-20" />
                            <Skeleton class="mb-1 h-6 w-28" />
                            <Skeleton class="h-4 w-20" />
                        </div>
                    </div>
                    <div
                        class="flex items-center gap-4 rounded-[20px] border border-border/40 bg-card p-4 lg:p-5"
                    >
                        <Skeleton class="h-10 w-10 shrink-0 rounded-xl" />
                        <div>
                            <Skeleton class="mb-1 h-3 w-20" />
                            <Skeleton class="mb-1 h-6 w-28" />
                            <Skeleton class="h-4 w-20" />
                        </div>
                    </div>
                </div>
                <div
                    class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                >
                    <Skeleton class="mb-1 h-5 w-48" />
                    <Skeleton class="mb-6 h-3 w-64" />
                    <Skeleton class="h-[350px] w-full rounded-xl" />
                </div>
                <div
                    class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                >
                    <Skeleton class="mb-1 h-5 w-48" />
                    <Skeleton class="mb-6 h-3 w-64" />
                    <div class="space-y-3">
                        <div
                            v-for="i in 5"
                            :key="i"
                            class="flex items-center gap-4 border-b border-border/20 py-2"
                        >
                            <Skeleton class="h-4 w-24" />
                            <Skeleton class="ml-auto h-4 w-20" />
                            <Skeleton class="h-4 w-20" />
                            <Skeleton class="h-4 w-20" />
                        </div>
                    </div>
                </div>
            </div>
        </template>
        <template v-else>
            <div
                class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-8 md:pb-8"
            >
                <!-- Header Section (Compact Hero) -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-yearly-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
                        tour.highlightClass(1),
                    ]"
                >
                    <!-- Background abstract shapes -->
                    <div
                        class="absolute -top-12 -right-12 h-32 w-32 rounded-full bg-primary/5 blur-2xl"
                    ></div>
                    <div
                        class="absolute -bottom-12 -left-12 h-32 w-32 rounded-full bg-secondary/5 blur-2xl"
                    ></div>

                    <div
                        class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                    >
                        <div class="flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <div
                                    class="rounded-lg bg-primary/10 p-1 text-primary"
                                >
                                    <Calendar class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Yearly</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-semibold tracking-tight text-foreground sm:text-2xl"
                            >
                                Annual
                                <span class="text-primary">Overview</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                Full financial summary for
                                <span class="font-bold text-foreground">{{
                                    props.currentYear
                                }}</span
                                >. You've earned
                                <span class="font-bold text-fin-gain">{{
                                    displayStats.find(
                                        (s) =>
                                            s.label.toLowerCase() ===
                                            'year income',
                                    )?.value
                                }}</span>
                                and spent
                                <span class="font-bold text-fin-loss">{{
                                    displayStats.find(
                                        (s) =>
                                            s.label.toLowerCase() ===
                                            'year expenses',
                                    )?.value
                                }}</span>
                                with a net of
                                <span
                                    :class="[
                                        'font-bold',
                                        (displayStats.find(
                                            (s) =>
                                                s.label.toLowerCase() ===
                                                'year net',
                                        )?.rawValue ?? 0) >= 0
                                            ? 'text-fin-gain'
                                            : 'text-fin-loss',
                                    ]"
                                >
                                    {{
                                        displayStats.find(
                                            (s) =>
                                                s.label.toLowerCase() ===
                                                'year net',
                                        )?.value
                                    }} </span
                                >.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Best/Worst Month -->
                <div
                    v-if="bestMonth || worstMonth"
                    class="animate-fade-up stagger-4 grid gap-4 md:grid-cols-2"
                >
                    <div
                        v-if="bestMonth"
                        class="surface-card flex items-center gap-4 p-4 lg:p-5"
                    >
                        <div class="shrink-0 rounded-xl bg-fin-gain/10 p-2.5">
                            <ArrowUpRight class="h-5 w-5 text-fin-gain" />
                        </div>
                        <div>
                            <p
                                class="font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                            >
                                Best Month
                            </p>
                            <p
                                class="mt-0.5 font-sans text-lg font-bold text-foreground"
                            >
                                {{ bestMonth.month }}
                            </p>
                            <p class="font-mono text-sm text-fin-gain">
                                +{{ formatCurrency(bestMonth.net) }} net
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="worstMonth"
                        class="surface-card flex items-center gap-4 p-4 lg:p-5"
                    >
                        <div class="shrink-0 rounded-xl bg-fin-loss/10 p-2.5">
                            <ArrowDownRight class="h-5 w-5 text-fin-loss" />
                        </div>
                        <div>
                            <p
                                class="font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                            >
                                Worst Month
                            </p>
                            <p
                                class="mt-0.5 font-sans text-lg font-bold text-foreground"
                            >
                                {{ worstMonth.month }}
                            </p>
                            <p
                                class="font-mono text-sm"
                                :class="
                                    worstMonth.net >= 0
                                        ? 'text-fin-gain'
                                        : 'text-fin-loss'
                                "
                            >
                                {{ worstMonth.net >= 0 ? '+' : ''
                                }}{{ formatCurrency(worstMonth.net) }} net
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Monthly Bar Chart -->
                <div
                    :class="[
                        'surface-card animate-fade-up stagger-5 tour-yearly-chart p-5 lg:p-6',
                        tour.highlightClass(2),
                    ]"
                >
                    <div class="mb-1 flex items-center gap-2">
                        <div class="rounded-lg bg-primary/8 p-1.5">
                            <Calendar class="h-4 w-4 text-primary" />
                        </div>
                        <h2
                            class="font-display text-sm font-bold tracking-tight text-foreground"
                        >
                            Monthly Comparison
                        </h2>
                    </div>
                    <p
                        class="mt-0.5 ml-9 font-sans text-[11px] text-muted-foreground"
                    >
                        Income vs expenses for each month in
                        {{ props.currentYear }}
                    </p>

                    <div
                        v-if="
                            props.monthlyData.some(
                                (m) => m.income > 0 || m.expenses > 0,
                            )
                        "
                        class="relative mt-6"
                        style="height: 350px; position: relative"
                    >
                        <BarChart
                            :key="JSON.stringify(monthlyChart)"
                            :data="monthlyChart"
                            :options="barChartOptions"
                            style="position: relative; height: 100%"
                        />
                    </div>
                    <div
                        v-else
                        class="mt-6 flex h-80 flex-col items-center justify-center"
                    >
                        <Calendar
                            class="mb-3 h-12 w-12 text-muted-foreground/20"
                        />
                        <p class="font-sans text-sm text-muted-foreground">
                            No data available for {{ props.currentYear }}
                        </p>
                    </div>
                </div>

                <!-- Monthly Breakdown Table -->
                <div class="surface-card animate-fade-up stagger-5 p-5 lg:p-6">
                    <h2
                        class="font-display text-sm font-bold tracking-tight text-foreground"
                    >
                        Monthly Breakdown
                    </h2>
                    <p
                        class="mt-0.5 mb-6 font-sans text-[11px] text-muted-foreground"
                    >
                        Detailed income, expenses, and net income for each month
                        in {{ props.currentYear }}
                    </p>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-border/50">
                                    <th
                                        class="px-4 py-3 text-left font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                                    >
                                        Month
                                    </th>
                                    <th
                                        class="px-4 py-3 text-right font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                                    >
                                        Income
                                    </th>
                                    <th
                                        class="px-4 py-3 text-right font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                                    >
                                        Expenses
                                    </th>
                                    <th
                                        class="px-4 py-3 text-right font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase"
                                    >
                                        Net
                                    </th>
                                    <th
                                        class="hidden w-48 px-4 py-3 text-left font-sans text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase md:table-cell"
                                    >
                                        Distribution
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, index) in props.monthlyData"
                                    :key="index"
                                    :class="[
                                        'border-b border-border/20 transition-colors duration-200 hover:bg-accent/20',
                                        row.income === 0 && row.expenses === 0
                                            ? 'opacity-40'
                                            : '',
                                    ]"
                                >
                                    <td
                                        class="px-4 py-3.5 font-sans text-sm font-semibold text-foreground"
                                    >
                                        {{ row.month }}
                                    </td>
                                    <td
                                        class="px-4 py-3.5 text-right font-mono text-sm text-fin-gain"
                                    >
                                        {{ formatCurrency(row.income) }}
                                    </td>
                                    <td
                                        class="px-4 py-3.5 text-right font-mono text-sm text-fin-loss"
                                    >
                                        {{ formatCurrency(row.expenses) }}
                                    </td>
                                    <td
                                        :class="[
                                            'px-4 py-3.5 text-right font-mono text-sm font-bold',
                                            row.net >= 0
                                                ? 'text-fin-gain'
                                                : 'text-fin-loss',
                                        ]"
                                    >
                                        {{ row.net >= 0 ? '+' : ''
                                        }}{{ formatCurrency(row.net) }}
                                    </td>
                                    <td
                                        class="hidden px-4 py-3.5 md:table-cell"
                                    >
                                        <div
                                            v-if="
                                                row.income > 0 ||
                                                row.expenses > 0
                                            "
                                            class="flex items-center gap-1"
                                        >
                                            <div
                                                class="h-1.5 rounded-full bg-fin-gain"
                                                :style="{
                                                    width:
                                                        (row.income /
                                                            maxAmount) *
                                                            100 +
                                                        '%',
                                                    minWidth: '2px',
                                                }"
                                            ></div>
                                            <div
                                                class="h-1.5 rounded-full bg-fin-loss"
                                                :style="{
                                                    width:
                                                        (row.expenses /
                                                            maxAmount) *
                                                            100 +
                                                        '%',
                                                    minWidth: '2px',
                                                }"
                                            ></div>
                                        </div>
                                        <div
                                            v-else
                                            class="h-1.5 w-full rounded-full bg-muted/30"
                                        ></div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </template>
    </AppLayout>

    <OnboardingTour
        :show="tour.showOnboarding.value"
        :step="tour.onboardingStep.value"
        :total="tour.totalSteps"
        :current-step="tour.currentStep.value"
        :tooltip-style="tour.tooltipStyle.value"
        :tooltip-side="tour.tooltipSide.value"
        @next="tour.nextStep()"
        @prev="tour.prevStep()"
        @close="tour.completeOnboarding()"
    />
</template>
