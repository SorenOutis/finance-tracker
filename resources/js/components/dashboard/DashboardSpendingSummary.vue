<script setup lang="ts">
import { Chart as ChartJS, registerables } from 'chart.js';
import { AlertCircle, Flame, TrendingDown } from 'lucide-vue-next';
import { computed } from 'vue';
import { Line as LineChart } from 'vue-chartjs';
import { useChartDefaults } from '@/composables/useChartDefaults';
import { formatCurrency } from '@/utils/currency';

ChartJS.register(...registerables);

interface DailySpendingItem {
    day: number;
    amount: number;
}

interface TopExpense {
    amount: number;
    category: string;
    description?: string;
    date: string;
}

const props = defineProps<{
    dailySpending: DailySpendingItem[];
    monthLabel: string;
    topExpense: TopExpense | null;
    savingsStreak: number;
}>();

const { chartColors, isDark } = useChartDefaults();

const sparklineData = computed(() => {
    if (!props.dailySpending?.length) return { labels: [], datasets: [] };
    return {
        labels: props.dailySpending.map((d) => d.day.toString()),
        datasets: [
            {
                data: props.dailySpending.map((d) => d.amount),
                borderColor: chartColors.loss,
                backgroundColor: chartColors.lossMuted,
                borderWidth: 2,
                tension: 0.4,
                fill: true,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHoverBackgroundColor: chartColors.loss,
                pointHoverBorderColor: '#fff',
                pointHoverBorderWidth: 2,
            },
        ],
    };
});

const sparkOpts = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: isDark.value ? '#0c0c0c' : '#18181b',
            titleColor: '#f8eddc',
            bodyColor: '#f8eddc',
            borderColor: isDark.value ? '#262626' : '#dcdcdc',
            borderWidth: 1,
            cornerRadius: 8,
            padding: 10,
            displayColors: false,
            callbacks: {
                title: (i: { label: string }[]) => `Day ${i[0].label}`,
                label: (i: { raw: unknown }) => formatCurrency(Number(i.raw)),
            },
        },
    },
    scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
    interaction: { mode: 'index' as const, intersect: false },
    animation: { duration: 1000, easing: 'easeInOutQuart' as const },
}));
</script>

<template>
    <div
        class="animate-fade-up stagger-5 grid min-w-0 gap-3 sm:gap-4 md:grid-cols-3"
    >
        <!-- Daily Spending Sparkline -->
        <div
            class="surface-card min-w-0 overflow-hidden rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4 md:col-span-2"
        >
            <h2
                class="font-display text-xs font-bold text-foreground sm:text-sm"
            >
                Daily Spending
            </h2>
            <p
                class="mb-2 font-sans text-[8px] text-muted-foreground sm:mb-3 sm:text-[10px]"
            >
                {{ monthLabel }}
            </p>
            <div
                v-if="dailySpending?.some((d) => d.amount > 0)"
                class="relative h-30 w-full min-w-0 sm:h-35"
            >
                <LineChart
                    :key="JSON.stringify(sparklineData)"
                    :data="sparklineData"
                    :options="sparkOpts"
                    style="position: relative; height: 100%"
                />
            </div>
            <div v-else class="flex h-24 items-center justify-center sm:h-32">
                <div class="text-center">
                    <TrendingDown
                        class="mx-auto mb-1 h-5 w-5 text-muted-foreground/20 sm:h-6 sm:w-6"
                    />
                    <p
                        class="font-sans text-[8px] text-muted-foreground sm:text-[10px]"
                    >
                        No spending data
                    </p>
                </div>
            </div>
        </div>

        <!-- Top Expense + Streak -->
        <div class="grid grid-cols-2 gap-3 md:block md:space-y-3">
            <div
                v-if="topExpense"
                class="surface-card rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
            >
                <div class="mb-1.5 flex items-center gap-1.5 sm:mb-2">
                    <AlertCircle
                        class="h-3 w-3 text-fin-loss sm:h-3.5 sm:w-3.5"
                    />
                    <p
                        class="font-sans text-[8px] font-semibold text-muted-foreground sm:text-[10px]"
                    >
                        Biggest Expense
                    </p>
                </div>
                <p
                    class="font-mono text-base font-bold text-fin-loss sm:text-lg"
                >
                    {{ formatCurrency(topExpense.amount) }}
                </p>
                <p
                    class="mt-0.5 text-[10px] font-semibold text-foreground sm:mt-1 sm:text-[11px]"
                >
                    {{ topExpense.category }}
                </p>
                <p
                    v-if="topExpense.description"
                    class="mt-0.5 truncate text-[8px] text-muted-foreground sm:text-[10px]"
                >
                    {{ topExpense.description }}
                </p>
            </div>

            <div
                class="surface-card rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
            >
                <div class="mb-1.5 flex items-center gap-1.5 sm:mb-2">
                    <Flame class="h-3 w-3 text-primary sm:h-3.5 sm:w-3.5" />
                    <p
                        class="font-sans text-[8px] font-semibold text-muted-foreground sm:text-[10px]"
                    >
                        Savings Streak
                    </p>
                </div>
                <p
                    class="font-mono text-xl font-bold text-foreground sm:text-2xl"
                >
                    {{ savingsStreak }}
                </p>
                <p
                    class="font-sans text-[8px] text-muted-foreground sm:text-[10px]"
                >
                    consecutive month{{ savingsStreak !== 1 ? 's' : '' }}
                    saving
                </p>
            </div>
        </div>
    </div>
</template>
