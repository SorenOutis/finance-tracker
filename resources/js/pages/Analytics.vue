<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import { Chart as ChartJS, registerables } from 'chart.js';
import gsap from 'gsap';
import {
    TrendingUp,
    TrendingDown,
    BarChart3,
    PieChart,
    ArrowRight,
} from 'lucide-vue-next';
import { computed } from 'vue';
import { onMounted } from 'vue';
import {
    Line as LineChart,
    Bar as BarChart,
    Doughnut as DoughnutChart,
} from 'vue-chartjs';
import OnboardingTour from '@/components/OnboardingTour.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useChartDefaults } from '@/composables/useChartDefaults';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import AppLayout from '@/layouts/AppLayout.vue';
import { analytics, yearly } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

ChartJS.register(...registerables);

interface TrendItem {
    month: string;
    income: number;
    expenses: number;
}

interface CategoryItem {
    name: string;
    amount: number;
    percentage: number;
}

interface Props {
    trendData: TrendItem[];
    categoryData: CategoryItem[];
}

const props = defineProps<Props>();

const { isLoading } = usePageLoading(500);

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Analytics',
        href: analytics(),
    },
];

const {
    chartColors,
    lineChartOptions,
    barChartOptions,
    doughnutChartOptions,
    isDark,
} = useChartDefaults();

// Summary stats computed from trend data
const totalYearIncome = computed(
    () => props.trendData?.reduce((sum, d) => sum + d.income, 0) ?? 0,
);
const totalYearExpenses = computed(
    () => props.trendData?.reduce((sum, d) => sum + d.expenses, 0) ?? 0,
);
const totalYearNet = computed(
    () => totalYearIncome.value - totalYearExpenses.value,
);

// Best/worst months
const bestMonth = computed(() => {
    if (!props.trendData || props.trendData.length === 0) return null;
    const withNet = props.trendData.map((d) => ({
        ...d,
        net: d.income - d.expenses,
    }));
    return withNet.reduce(
        (best, d) => (d.net > best.net ? d : best),
        withNet[0],
    );
});

const worstMonth = computed(() => {
    if (!props.trendData || props.trendData.length === 0) return null;
    const withNet = props.trendData
        .filter((d) => d.income > 0 || d.expenses > 0)
        .map((d) => ({ ...d, net: d.income - d.expenses }));
    if (withNet.length === 0) return null;
    return withNet.reduce(
        (worst, d) => (d.net < worst.net ? d : worst),
        withNet[0],
    );
});

// Income vs Expenses Trend Chart
const incomeExpensesChart = computed(() => {
    if (!props.trendData || props.trendData.length === 0) {
        return { labels: [], datasets: [] };
    }

    return {
        labels: props.trendData.map((d) => d.month),
        datasets: [
            {
                label: 'Income',
                data: props.trendData.map((d) => d.income),
                borderColor: chartColors.teal,
                backgroundColor: (context: any) => {
                    const { ctx, chartArea } = context.chart;
                    if (!chartArea) return chartColors.tealMuted;
                    const gradient = ctx.createLinearGradient(
                        0,
                        chartArea.top,
                        0,
                        chartArea.bottom,
                    );
                    gradient.addColorStop(0, chartColors.tealMuted);
                    gradient.addColorStop(1, 'oklch(0.6 0.118 184.704 / 0.01)');
                    return gradient;
                },
                borderWidth: 3,
                tension: 0.4,
                fill: true,
                pointRadius: 5,
                pointHoverRadius: 7,
                pointBackgroundColor: chartColors.teal,
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
            },
            {
                label: 'Expenses',
                data: props.trendData.map((d) => d.expenses),
                borderColor: chartColors.loss,
                backgroundColor: (context: any) => {
                    const { ctx, chartArea } = context.chart;
                    if (!chartArea) return chartColors.lossMuted;
                    const gradient = ctx.createLinearGradient(
                        0,
                        chartArea.top,
                        0,
                        chartArea.bottom,
                    );
                    gradient.addColorStop(0, chartColors.lossMuted);
                    gradient.addColorStop(1, 'oklch(0.62 0.22 18 / 0.01)');
                    return gradient;
                },
                borderWidth: 3,
                tension: 0.4,
                fill: true,
                pointRadius: 5,
                pointHoverRadius: 7,
                pointBackgroundColor: chartColors.loss,
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
            },
        ],
    };
});

// Monthly Net Income Chart
const netIncomeChart = computed(() => {
    if (!props.trendData || props.trendData.length === 0) {
        return { labels: [], datasets: [] };
    }

    return {
        labels: props.trendData.map((d) => d.month),
        datasets: [
            {
                label: 'Net Income',
                data: props.trendData.map((d) => d.income - d.expenses),
                backgroundColor: props.trendData.map((d) =>
                    d.income - d.expenses >= 0
                        ? chartColors.gain
                        : chartColors.loss,
                ),
                borderRadius: 6,
                borderSkipped: false,
            },
        ],
    };
});

// Expenses by Category Chart
const categoryChart = computed(() => {
    if (!props.categoryData || props.categoryData.length === 0) {
        return { labels: [], datasets: [] };
    }

    const categoryColors = [
        chartColors.teal,
        chartColors.azure,
        chartColors.amber,
        chartColors.slate,
        chartColors.loss,
    ];

    return {
        labels: props.categoryData.map((c) => c.name),
        datasets: [
            {
                data: props.categoryData.map((c) => c.amount),
                backgroundColor: props.categoryData.map(
                    (_, i) => categoryColors[i % categoryColors.length],
                ),
                borderColor: isDark.value
                    ? 'oklch(0.269 0 0)'
                    : 'oklch(0.922 0 0)',
                borderWidth: 2,
                hoverOffset: 4,
            },
        ],
    };
});

// Top category
const topCategory = computed(() => {
    if (props.categoryData && props.categoryData.length > 0) {
        return props.categoryData[0];
    }
    return null;
});

// Category colors for the breakdown list
const categoryBarColors = [
    chartColors.teal,
    chartColors.azure,
    chartColors.amber,
    chartColors.slate,
    chartColors.loss,
];

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-analytics', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Financial Analytics',
        description:
            'Get insights into your yearly financial performance with interactive charts and breakdowns.',
        targetSelector: '.tour-analytics-hero',
    },
    {
        title: 'Income vs Expenses',
        description:
            'Track your monthly income and expense trends with line and bar charts for the full year.',
        targetSelector: '.tour-analytics-charts',
    },
    {
        title: 'Category Breakdown',
        description:
            'See where your money is going with category breakdowns and top spending analysis.',
    },
]);

onMounted(() => {
    // Start onboarding after charts render
    if (!seenTour.value && !(page.props.auth?.user as any)?.is_onboarded) {
        setTimeout(() => {
            tour.showOnboarding.value = true;
            setTimeout(tour.updateTooltipPosition, 300);
        }, 600);
    }

    gsap.from('.animate-bar-fill', {
        scaleX: 0,
        duration: 1.5,
        stagger: 0.1,
        ease: 'expo.out',
        delay: 0.5,
    });
});
</script>

<template>
    <Head title="Analytics" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <div
                class="flex h-full flex-1 animate-pulse flex-col gap-5 p-4 pb-28 sm:p-8 md:gap-8 md:pb-12"
            >
                <div
                    class="rounded-[24px] border border-border/50 bg-card p-4 sm:p-5"
                >
                    <div
                        class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center"
                    >
                        <div class="flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <Skeleton class="h-6 w-6 rounded-lg" />
                                <Skeleton class="h-3 w-20" />
                            </div>
                            <Skeleton class="mb-2 h-7 w-48" />
                            <Skeleton class="h-4 w-72" />
                        </div>
                        <Skeleton class="h-10 w-40 rounded-xl" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div
                        class="rounded-[20px] border border-border/40 bg-card p-4 lg:p-5"
                    >
                        <div class="flex items-center gap-4">
                            <Skeleton class="h-10 w-10 shrink-0 rounded-xl" />
                            <div>
                                <Skeleton class="mb-1 h-3 w-20" />
                                <Skeleton class="mb-1 h-6 w-28" />
                                <Skeleton class="h-4 w-20" />
                            </div>
                        </div>
                    </div>
                    <div
                        class="rounded-[20px] border border-border/40 bg-card p-4 lg:p-5"
                    >
                        <div class="flex items-center gap-4">
                            <Skeleton class="h-10 w-10 shrink-0 rounded-xl" />
                            <div>
                                <Skeleton class="mb-1 h-3 w-20" />
                                <Skeleton class="mb-1 h-6 w-28" />
                                <Skeleton class="h-4 w-20" />
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                >
                    <Skeleton class="mb-1 h-5 w-48" />
                    <Skeleton class="mb-6 h-3 w-56" />
                    <Skeleton
                        class="h-[300px] w-full rounded-xl sm:h-[400px]"
                    />
                </div>
                <div
                    class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                >
                    <Skeleton class="mb-1 h-5 w-48" />
                    <Skeleton class="mb-6 h-3 w-56" />
                    <Skeleton
                        class="h-[300px] w-full rounded-xl sm:h-[400px]"
                    />
                </div>
                <div class="grid gap-6 md:grid-cols-2">
                    <div
                        class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                    >
                        <Skeleton class="mb-1 h-5 w-48" />
                        <Skeleton class="mb-6 h-3 w-56" />
                        <Skeleton
                            class="h-[250px] w-full rounded-full sm:h-[300px]"
                        />
                    </div>
                    <div
                        class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                    >
                        <Skeleton class="mb-1 h-5 w-48" />
                        <Skeleton class="mb-4 h-3 w-56" />
                        <div v-for="i in 4" :key="i" class="mb-4">
                            <div class="mb-1 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <Skeleton
                                        class="h-2.5 w-2.5 rounded-full"
                                    />
                                    <Skeleton class="h-4 w-20" />
                                </div>
                                <div class="flex items-center gap-3">
                                    <Skeleton class="h-3 w-10" />
                                    <Skeleton class="h-4 w-20" />
                                </div>
                            </div>
                            <Skeleton class="h-2 w-full rounded-full" />
                        </div>
                    </div>
                </div>
            </div>
        </template>
        <template v-else>
            <div
                class="flex h-full flex-1 flex-col gap-5 p-4 pb-28 sm:p-8 md:gap-8 md:pb-12"
            >
                <!-- Header Section (Compact Hero) -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-analytics-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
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
                        class="relative flex flex-col justify-between gap-6 lg:flex-row lg:items-center"
                    >
                        <div class="flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <div
                                    class="rounded-lg bg-primary/10 p-1 text-primary"
                                >
                                    <BarChart3 class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Insights</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-black tracking-tight text-foreground sm:text-2xl"
                            >
                                Financial
                                <span class="text-primary">Analytics</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                This year you've earned
                                <span class="font-bold text-fin-gain">{{
                                    formatCurrency(totalYearIncome)
                                }}</span>
                                and spent
                                <span class="font-bold text-fin-loss">{{
                                    formatCurrency(totalYearExpenses)
                                }}</span
                                >, resulting in a net profit of
                                <span
                                    :class="[
                                        'font-bold',
                                        totalYearNet >= 0
                                            ? 'text-fin-gain'
                                            : 'text-fin-loss',
                                    ]"
                                    >{{ formatCurrency(totalYearNet) }}</span
                                >.
                            </p>
                        </div>

                        <div class="flex flex-shrink-0 items-center gap-3">
                            <Link
                                :href="yearly().url"
                                class="group flex items-center gap-2 rounded-xl border border-border/50 bg-card px-4 py-2 text-xs font-bold text-foreground shadow-sm transition-all hover:bg-muted active:scale-[0.98]"
                            >
                                Check Yearly Report
                                <ArrowRight
                                    class="h-3.5 w-3.5 transition-transform group-hover:translate-x-1"
                                />
                            </Link>
                        </div>
                    </div>
                </div>
                <!-- Best/Worst Month Callout -->
                <div
                    v-if="bestMonth || worstMonth"
                    class="animate-fade-up stagger-5 grid grid-cols-2 gap-3"
                >
                    <div
                        v-if="bestMonth"
                        class="surface-card premium-hover flex items-center gap-4 p-4 lg:p-5"
                    >
                        <div class="shrink-0 rounded-xl bg-fin-gain/10 p-2.5">
                            <TrendingUp class="h-5 w-5 text-fin-gain" />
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
                                +{{ formatCurrency(bestMonth.net) }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="worstMonth"
                        class="surface-card premium-hover flex items-center gap-4 p-4 lg:p-5"
                    >
                        <div class="shrink-0 rounded-xl bg-fin-loss/10 p-2.5">
                            <TrendingDown class="h-5 w-5 text-fin-loss" />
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
                                }}{{ formatCurrency(worstMonth.net) }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Income vs Expenses Trend -->
                <div
                    :class="[
                        'surface-card premium-hover animate-fade-up stagger-5 tour-analytics-charts p-5 lg:p-6',
                        tour.highlightClass(2),
                    ]"
                >
                    <div class="mb-1 flex items-center gap-2">
                        <div class="rounded-lg bg-primary/8 p-1.5">
                            <TrendingUp class="h-4 w-4 text-primary" />
                        </div>
                        <h2
                            class="font-display text-sm font-bold tracking-tight text-foreground"
                        >
                            Income vs Expenses Trend
                        </h2>
                    </div>
                    <p
                        class="mt-0.5 ml-9 font-sans text-[11px] text-muted-foreground"
                    >
                        Monthly comparison of income and expenses
                    </p>

                    <div
                        v-if="props.trendData && props.trendData.length > 0"
                        class="relative mt-6 h-[300px] w-full overflow-hidden sm:h-[400px]"
                    >
                        <LineChart
                            :key="JSON.stringify(incomeExpensesChart)"
                            :data="incomeExpensesChart"
                            :options="lineChartOptions"
                            class="h-full w-full"
                        />
                    </div>
                    <div
                        v-else
                        class="mt-6 flex h-96 flex-col items-center justify-center"
                    >
                        <TrendingUp
                            class="mb-3 h-12 w-12 text-muted-foreground/20"
                        />
                        <p class="font-sans text-sm text-muted-foreground">
                            No trend data available yet
                        </p>
                        <p
                            class="mt-1 font-sans text-[11px] text-muted-foreground/70"
                        >
                            Start adding income and expenses to see trends
                        </p>
                    </div>
                </div>

                <!-- Monthly Net Income -->
                <div
                    class="surface-card premium-hover animate-fade-up stagger-5 p-5 lg:p-6"
                >
                    <div class="mb-1 flex items-center gap-2">
                        <div class="rounded-lg bg-primary/8 p-1.5">
                            <BarChart3 class="h-4 w-4 text-primary" />
                        </div>
                        <h2
                            class="font-display text-sm font-bold tracking-tight text-foreground"
                        >
                            Monthly Net Income
                        </h2>
                    </div>
                    <p
                        class="mt-0.5 ml-9 font-sans text-[11px] text-muted-foreground"
                    >
                        Your earnings after expenses each month
                    </p>

                    <div
                        v-if="props.trendData && props.trendData.length > 0"
                        class="relative mt-6 h-[300px] w-full overflow-hidden sm:h-[400px]"
                    >
                        <BarChart
                            :key="JSON.stringify(netIncomeChart)"
                            :data="netIncomeChart"
                            :options="barChartOptions"
                            class="h-full w-full"
                        />
                    </div>
                    <div
                        v-else
                        class="mt-6 flex h-96 flex-col items-center justify-center"
                    >
                        <BarChart3
                            class="mb-3 h-12 w-12 text-muted-foreground/20"
                        />
                        <p class="font-sans text-sm text-muted-foreground">
                            No data available
                        </p>
                    </div>
                </div>

                <!-- Expenses by Category -->
                <div
                    class="animate-fade-up stagger-5 grid gap-6 md:grid-cols-2"
                >
                    <!-- Doughnut Chart -->
                    <div class="surface-card premium-hover p-5 lg:p-6">
                        <div class="flex items-start justify-between">
                            <div>
                                <div class="mb-1 flex items-center gap-2">
                                    <div class="rounded-lg bg-primary/8 p-1.5">
                                        <PieChart
                                            class="h-4 w-4 text-primary"
                                        />
                                    </div>
                                    <h2
                                        class="font-display text-sm font-bold tracking-tight text-foreground"
                                    >
                                        Expenses by Category
                                    </h2>
                                </div>
                                <p
                                    class="mt-0.5 ml-9 font-sans text-[11px] text-muted-foreground"
                                >
                                    Breakdown of your spending patterns
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="
                                props.categoryData &&
                                props.categoryData.length > 0 &&
                                props.categoryData[0].amount > 0
                            "
                            class="relative mt-6 h-[250px] w-full overflow-hidden sm:h-[300px]"
                        >
                            <DoughnutChart
                                :key="JSON.stringify(categoryChart)"
                                :data="categoryChart"
                                :options="doughnutChartOptions"
                                class="h-full w-full"
                            />
                        </div>
                        <div
                            v-else
                            class="mt-6 flex h-72 flex-col items-center justify-center"
                        >
                            <PieChart
                                class="mb-3 h-12 w-12 text-muted-foreground/20"
                            />
                            <p class="font-sans text-sm text-muted-foreground">
                                No category data available
                            </p>
                        </div>
                    </div>

                    <!-- Category Breakdown Bars -->
                    <div class="surface-card p-5 lg:p-6">
                        <h2
                            class="font-display text-sm font-bold tracking-tight text-foreground"
                        >
                            Category Ranking
                        </h2>
                        <p
                            class="mt-0.5 mb-6 font-sans text-[11px] text-muted-foreground"
                        >
                            Top spending categories this year
                        </p>

                        <div
                            v-if="
                                props.categoryData &&
                                props.categoryData.length > 0 &&
                                props.categoryData[0].amount > 0
                            "
                            class="space-y-4"
                        >
                            <div
                                v-for="(cat, idx) in props.categoryData"
                                :key="cat.name"
                                class="group"
                            >
                                <div
                                    class="mb-1.5 flex items-center justify-between"
                                >
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="h-2.5 w-2.5 shrink-0 rounded-full"
                                            :style="{
                                                backgroundColor:
                                                    categoryBarColors[
                                                        idx %
                                                            categoryBarColors.length
                                                    ],
                                            }"
                                        ></span>
                                        <span
                                            class="font-sans text-sm font-semibold text-foreground"
                                            >{{ cat.name }}</span
                                        >
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="font-sans text-xs font-medium text-muted-foreground"
                                            >{{ cat.percentage }}%</span
                                        >
                                        <span
                                            class="font-mono text-sm font-bold text-foreground"
                                            >{{
                                                formatCurrency(cat.amount)
                                            }}</span
                                        >
                                    </div>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-muted/40"
                                >
                                    <div
                                        class="animate-bar-fill h-full origin-left rounded-full"
                                        :style="{
                                            width: cat.percentage + '%',
                                            backgroundColor:
                                                categoryBarColors[
                                                    idx %
                                                        categoryBarColors.length
                                                ],
                                            animationDelay: idx * 120 + 'ms',
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <div
                            v-else
                            class="flex h-72 flex-col items-center justify-center"
                        >
                            <PieChart
                                class="mb-3 h-12 w-12 text-muted-foreground/20"
                            />
                            <p class="font-sans text-sm text-muted-foreground">
                                No category data yet
                            </p>
                        </div>

                        <!-- Top category callout -->
                        <div
                            v-if="topCategory && topCategory.amount > 0"
                            class="mt-6 rounded-xl border border-border/30 bg-muted/30 p-3"
                        >
                            <p
                                class="font-sans text-[11px] text-muted-foreground"
                            >
                                Top Category
                            </p>
                            <div class="mt-1 flex items-center justify-between">
                                <span
                                    class="font-sans text-sm font-bold text-foreground"
                                    >{{ topCategory.name }}</span
                                >
                                <span
                                    class="font-mono text-lg font-bold text-foreground"
                                    >{{
                                        formatCurrency(topCategory.amount)
                                    }}</span
                                >
                            </div>
                        </div>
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
