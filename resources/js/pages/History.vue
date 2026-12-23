<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Search,
    ArrowDownRight,
    ArrowUpRight,
    History as HistoryIcon,
    Trash2,
    Inbox,
    Download,
} from 'lucide-vue-next';
import { ref, computed, watch, onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import PullToRefresh from '@/components/PullToRefresh.vue';
import SectionTabs from '@/components/SectionTabs.vue';
import HistorySkeleton from '@/components/Skeletons/HistorySkeleton.vue';
import SwipeToDelete from '@/components/SwipeToDelete.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { overviewTabs } from '@/lib/sectionTabs';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface AccountRef {
    id: number;
    name: string;
    color: string | null;
    type: string;
}
interface HistoryItem {
    id: string;
    raw_id: number;
    type: 'income' | 'expense';
    amount: number;
    category: string | null;
    description: string | null;
    date: string;
    account: AccountRef | null;
}

const props = defineProps<{ items: HistoryItem[]; query: string }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'History', href: '/history' }];

const { isLoading } = usePageLoading(500);

const { addToast } = useToast();
const { confirm } = useConfirm();

const search = ref(props.query || '');

let debounce: ReturnType<typeof setTimeout> | null = null;
watch(search, (val) => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get('/history', val ? { q: val } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 300);
});

const startOfDay = (d: Date) => {
    const x = new Date(d);
    x.setHours(0, 0, 0, 0);
    return x;
};
const today = startOfDay(new Date());
const yesterday = new Date(today);
yesterday.setDate(today.getDate() - 1);
const startOfWeek = new Date(today);
startOfWeek.setDate(today.getDate() - today.getDay());
const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);

const groupLabel = (dateStr: string) => {
    const d = startOfDay(new Date(dateStr));
    if (d.getTime() === today.getTime()) return 'Today';
    if (d.getTime() === yesterday.getTime()) return 'Yesterday';
    if (d >= startOfWeek) return 'This Week';
    if (d >= startOfMonth) return 'This Month';
    return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
};

const groupOrder = ['Today', 'Yesterday', 'This Week', 'This Month'];

const grouped = computed(() => {
    const map = new Map<string, HistoryItem[]>();
    for (const item of props.items) {
        const label = groupLabel(item.date);
        if (!map.has(label)) map.set(label, []);
        map.get(label)!.push(item);
    }
    const entries = Array.from(map.entries());
    entries.sort((a, b) => {
        const ai = groupOrder.indexOf(a[0]);
        const bi = groupOrder.indexOf(b[0]);
        if (ai !== -1 && bi !== -1) return ai - bi;
        if (ai !== -1) return -1;
        if (bi !== -1) return 1;
        // both are month-year; compare actual dates of first item
        return (
            new Date(b[1][0].date).getTime() - new Date(a[1][0].date).getTime()
        );
    });
    return entries;
});

const totalIncome = computed(() =>
    props.items
        .filter((i) => i.type === 'income')
        .reduce((s, i) => s + i.amount, 0),
);
const totalExpense = computed(() =>
    props.items
        .filter((i) => i.type === 'expense')
        .reduce((s, i) => s + i.amount, 0),
);

const formatDay = (dateStr: string) => {
    return new Date(dateStr).toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
};

const deleteItem = async (item: HistoryItem) => {
    const confirmed = await confirm({
        title: `Delete this ${item.type}?`,
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    const url =
        item.type === 'income'
            ? `/incomes/${item.raw_id}`
            : `/expenses/${item.raw_id}`;
    router.delete(url, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title:
                    item.type === 'income'
                        ? 'Income Deleted'
                        : 'Expense Deleted',
                message: item.category || 'Entry removed',
            });
        },
    });
};

const refreshHistory = () => {
    router.reload({ only: ['items', 'query'] });
};

// Onboarding
const tour = useOnboarding(
    [
        {
            title: 'Transaction History',
            description:
                'View all your income and expenses in one place, grouped by date for easy browsing.',
            targetSelector: '.tour-history-hero',
        },
        {
            title: 'Search & Stats',
            description:
                'Use the search bar to find transactions by category or description. The stats strip shows totals at a glance.',
            targetSelector: '.tour-history-search',
        },
        {
            title: 'Transaction List',
            description:
                'Each entry shows the type, amount, category, and date. Swipe to delete or use the trash icon on desktop.',
        },
    ],
    'seen-tour-history',
);

onMounted(() => {
    tour.startIfUnseen();
});
</script>

<template>
    <Head title="History" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="px-4 pt-4 sm:px-8 sm:pt-6">
            <SectionTabs :tabs="overviewTabs" />
        </div>

        <div class="flex h-full flex-1 flex-col gap-4 p-4 pb-24 sm:p-8 md:pb-8">
            <!-- Header -->
            <div
                :class="[
                    'tour-history-hero flex items-center justify-between gap-4',
                    tour.highlightClass(1),
                ]"
            >
                <div>
                    <div class="mb-1.5 flex items-center gap-2">
                        <div class="rounded-lg bg-primary/10 p-1.5">
                            <HistoryIcon class="h-3.5 w-3.5 text-primary" />
                        </div>
                        <span
                            class="text-[10px] font-bold text-muted-foreground/80"
                            >Transactions</span
                        >
                    </div>
                    <h1 class="font-display text-xl font-semibold sm:text-2xl">
                        Your <span class="text-primary">History</span>
                    </h1>
                </div>
                <a
                    href="/export/csv"
                    download
                    title="Export this month's transactions as CSV"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-border/60 bg-card px-3.5 py-2 text-xs font-semibold text-foreground shadow-xs transition-colors hover:bg-muted"
                >
                    <Download class="h-3.5 w-3.5" />
                    Export CSV
                </a>
            </div>

            <!-- Stat strip -->
            <div class="grid grid-cols-3 gap-2 sm:gap-3">
                <div class="rounded-2xl border border-border/50 bg-card p-3">
                    <p class="text-[9px] font-bold text-muted-foreground">
                        Total In
                    </p>
                    <p
                        class="mt-0.5 text-sm font-semibold text-primary sm:text-base"
                    >
                        +{{ formatCurrency(totalIncome) }}
                    </p>
                </div>
                <div class="rounded-2xl border border-border/50 bg-card p-3">
                    <p class="text-[9px] font-bold text-muted-foreground">
                        Total Out
                    </p>
                    <p
                        class="mt-0.5 text-sm font-semibold text-destructive sm:text-base"
                    >
                        -{{ formatCurrency(totalExpense) }}
                    </p>
                </div>
                <div class="rounded-2xl border border-border/50 bg-card p-3">
                    <p class="text-[9px] font-bold text-muted-foreground">
                        Entries
                    </p>
                    <p class="mt-0.5 text-sm font-semibold sm:text-base">
                        {{ items.length }}
                    </p>
                </div>
            </div>

            <!-- Search -->
            <div
                :class="[
                    'tour-history-search relative',
                    tour.highlightClass(2),
                ]"
            >
                <Search
                    class="absolute top-1/2 left-4 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search transactions"
                    aria-label="Search transactions"
                    class="w-full rounded-2xl border border-border/50 bg-card py-3 pr-4 pl-11 text-sm font-medium transition-colors placeholder:text-muted-foreground/50 focus:border-primary/40 focus:ring-2 focus:ring-primary/20 focus:outline-none"
                />
            </div>

            <template v-if="isLoading">
                <HistorySkeleton />
            </template>
            <template v-else>
                <PullToRefresh @refresh="refreshHistory">
                    <!-- Empty state -->
                    <div
                        v-if="!items.length"
                        class="flex flex-col items-center justify-center py-16 text-center"
                    >
                        <div class="mb-4 rounded-2xl bg-muted/30 p-4">
                            <Inbox class="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 class="mb-1 text-base font-bold">
                            No transactions found
                        </h3>
                        <p class="max-w-xs text-xs text-muted-foreground">
                            {{
                                search
                                    ? `No results for "${search}". Try a different search.`
                                    : 'Start tracking by adding income or expenses from the dashboard.'
                            }}
                        </p>
                    </div>

                    <!-- Grouped list -->
                    <div v-else class="flex flex-col gap-5">
                        <section v-for="[label, list] in grouped" :key="label">
                            <div
                                class="mb-2 flex items-baseline justify-between px-1"
                            >
                                <h2
                                    class="text-[10px] font-bold text-muted-foreground"
                                >
                                    {{ label }}
                                </h2>
                                <span
                                    class="text-[10px] font-medium text-muted-foreground/70"
                                    >{{ list.length }}
                                    {{
                                        list.length === 1 ? 'entry' : 'entries'
                                    }}</span
                                >
                            </div>
                            <ul class="flex flex-col gap-1.5">
                                <li v-for="item in list" :key="item.id">
                                    <SwipeToDelete
                                        :disabled="false"
                                        @delete="deleteItem(item)"
                                    >
                                        <div
                                            class="group flex items-center gap-3 rounded-2xl border border-border/40 bg-card p-3 transition-colors hover:border-primary/30"
                                        >
                                            <div
                                                :class="[
                                                    'flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl',
                                                    item.type === 'income'
                                                        ? 'bg-primary/10 text-primary'
                                                        : 'bg-destructive/10 text-destructive',
                                                ]"
                                            >
                                                <component
                                                    :is="
                                                        item.type === 'income'
                                                            ? ArrowDownRight
                                                            : ArrowUpRight
                                                    "
                                                    class="h-4 w-4"
                                                />
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div
                                                    class="flex items-center gap-2"
                                                >
                                                    <p
                                                        class="truncate text-sm font-bold"
                                                    >
                                                        {{
                                                            item.category ||
                                                            (item.type ===
                                                            'income'
                                                                ? 'Income'
                                                                : 'Expense')
                                                        }}
                                                    </p>
                                                    <span
                                                        v-if="item.account"
                                                        class="hidden items-center gap-1 rounded-md px-1.5 py-0.5 text-[9px] font-bold sm:inline-flex"
                                                        :style="{
                                                            backgroundColor:
                                                                (item.account
                                                                    .color ||
                                                                    '#3c4d3d') +
                                                                '20',
                                                            color:
                                                                item.account
                                                                    .color ||
                                                                '#3c4d3d',
                                                        }"
                                                        >{{
                                                            item.account.name
                                                        }}</span
                                                    >
                                                </div>
                                                <p
                                                    class="mt-0.5 truncate text-[11px] text-muted-foreground"
                                                >
                                                    {{ formatDay(item.date)
                                                    }}<span
                                                        v-if="item.description"
                                                    >
                                                        ·
                                                        {{
                                                            item.description
                                                        }}</span
                                                    >
                                                </p>
                                            </div>
                                            <div
                                                class="flex flex-shrink-0 items-center gap-2"
                                            >
                                                <p
                                                    :class="[
                                                        'text-sm font-semibold tabular-nums',
                                                        item.type === 'income'
                                                            ? 'text-primary'
                                                            : 'text-destructive',
                                                    ]"
                                                >
                                                    {{
                                                        item.type === 'income'
                                                            ? '+'
                                                            : '-'
                                                    }}{{
                                                        formatCurrency(
                                                            item.amount,
                                                        )
                                                    }}
                                                </p>
                                                <!-- Desktop hover delete button -->
                                                <button
                                                    @click="deleteItem(item)"
                                                    :aria-label="`Delete ${item.type}`"
                                                    class="rounded-lg p-1.5 text-muted-foreground opacity-100 transition-colors hover:bg-destructive/10 hover:text-destructive md:opacity-0 md:group-hover:opacity-100"
                                                >
                                                    <Trash2
                                                        class="h-3.5 w-3.5"
                                                    />
                                                </button>
                                            </div>
                                        </div>
                                    </SwipeToDelete>
                                </li>
                            </ul>
                        </section>
                    </div>
                </PullToRefresh>
            </template>
        </div>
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
