<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronRight,
    CalendarClock,
    CreditCard,
    ChevronLeft,
    Plus,
    X,
} from 'lucide-vue-next';
import { ref, computed } from 'vue';
import SectionTabs from '@/components/SectionTabs.vue';
import TransactionModal from '@/components/TransactionModal.vue';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface CalendarItem {
    id: string;
    type: 'income' | 'expense' | 'bill';
    amount: number;
    date: string;
    label: string;
    category: string;
}

interface AccountOption {
    id: number;
    name: string;
    type: string;
}

const props = defineProps<{
    items: CalendarItem[];
    accounts: AccountOption[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Calendar', href: '/calendar' },
];

const { addToast } = useToast();

const today = new Date();
const viewDate = ref(new Date(today.getFullYear(), today.getMonth(), 1));
const selectedDay = ref<number | null>(null);
const showAddModal = ref(false);

const pad = (value: number) => String(value).padStart(2, '0');
const toDateStr = (year: number, month: number, day: number) =>
    `${year}-${pad(month + 1)}-${pad(day)}`;

const currentMonth = computed(() =>
    viewDate.value.toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
    }),
);
const firstDay = computed(() =>
    new Date(
        viewDate.value.getFullYear(),
        viewDate.value.getMonth(),
        1,
    ).getDay(),
);
const daysInMonth = computed(() =>
    new Date(
        viewDate.value.getFullYear(),
        viewDate.value.getMonth() + 1,
        0,
    ).getDate(),
);
const calendarDays = computed(() =>
    Array.from({ length: daysInMonth.value }, (_, i) => i + 1),
);

const prevMonth = () => {
    viewDate.value = new Date(
        viewDate.value.getFullYear(),
        viewDate.value.getMonth() - 1,
        1,
    );
    selectedDay.value = null;
};
const nextMonth = () => {
    viewDate.value = new Date(
        viewDate.value.getFullYear(),
        viewDate.value.getMonth() + 1,
        1,
    );
    selectedDay.value = null;
};

const eventMap = computed(() => {
    const map: Record<string, CalendarItem[]> = {};
    for (const item of props.items) {
        if (!map[item.date]) map[item.date] = [];
        map[item.date].push(item);
    }
    return map;
});

const getDateStr = (day: number) =>
    toDateStr(viewDate.value.getFullYear(), viewDate.value.getMonth(), day);

const getEventsForDay = (day: number): CalendarItem[] =>
    eventMap.value[getDateStr(day)] || [];

const selectedDateStr = computed(() =>
    selectedDay.value ? getDateStr(selectedDay.value) : null,
);

const selectedEvents = computed(() =>
    selectedDay.value ? getEventsForDay(selectedDay.value) : [],
);

const selectDay = (day: number) => {
    selectedDay.value = selectedDay.value === day ? null : day;
};

const isToday = (day: number) =>
    today.getFullYear() === viewDate.value.getFullYear() &&
    today.getMonth() === viewDate.value.getMonth() &&
    today.getDate() === day;

const monthIncome = computed(() => {
    let total = 0;
    calendarDays.value.forEach((day) => {
        getEventsForDay(day)
            .filter((event) => event.type === 'income')
            .forEach((event) => (total += event.amount));
    });
    return total;
});

const monthExpense = computed(() => {
    let total = 0;
    calendarDays.value.forEach((day) => {
        getEventsForDay(day)
            .filter((event) => event.type === 'expense')
            .forEach((event) => (total += event.amount));
    });
    return total;
});

const monthBills = computed(() => {
    let total = 0;
    calendarDays.value.forEach((day) => {
        getEventsForDay(day)
            .filter((event) => event.type === 'bill')
            .forEach((event) => (total += event.amount));
    });
    return total;
});

const eventStyles = (type: CalendarItem['type']) => {
    if (type === 'income') {
        return {
            dot: 'bg-primary',
            chip: 'bg-primary/10 text-primary dark:text-primary',
            text: 'text-primary dark:text-primary',
            row: 'bg-primary/5',
            sign: '+',
        };
    }
    if (type === 'bill') {
        return {
            dot: 'bg-primary',
            chip: 'bg-primary/10 text-primary dark:text-primary',
            text: 'text-primary dark:text-primary',
            row: 'bg-primary/5',
            sign: '•',
        };
    }
    return {
        dot: 'bg-destructive',
        chip: 'bg-destructive/10 text-destructive dark:text-destructive',
        text: 'text-destructive dark:text-destructive',
        row: 'bg-destructive/5',
        sign: '-',
    };
};

const formatAmount = (amount: number) =>
    `₱${amount.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

const formatSelectedDate = computed(() => {
    if (!selectedDay.value) return '';
    return new Date(
        viewDate.value.getFullYear(),
        viewDate.value.getMonth(),
        selectedDay.value,
    ).toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    });
});

const expenseForm = useForm({
    amount: '',
    date: '',
    category: '',
    description: '',
    account_id: '' as string | number,
});

const openAddForSelectedDay = () => {
    if (!selectedDateStr.value) return;
    expenseForm.reset();
    expenseForm.date = selectedDateStr.value;
    showAddModal.value = true;
};

const addExpense = (data: any) => {
    if (!data.amount || Number(data.amount) <= 0) return;

    const onSuccess = () => {
        expenseForm.reset();
        showAddModal.value = false;
        addToast({
            type: 'success',
            title: 'Expense Added',
            message: `${formatAmount(Number(data.amount))} · ${data.category || 'Uncategorized'}`,
        });
    };

    if (data.receipt_photo) {
        const formData = new FormData();
        formData.append('amount', data.amount);
        formData.append('date', data.date);
        if (data.category) formData.append('category', data.category);
        if (data.description) formData.append('description', data.description);
        if (data.account_id)
            formData.append('account_id', String(data.account_id));
        formData.append('receipt_photo', data.receipt_photo);
        router.post('/expenses', formData, { preserveScroll: true, onSuccess });
        return;
    }

    expenseForm.amount = data.amount;
    expenseForm.date = data.date;
    expenseForm.category = data.category;
    expenseForm.description = data.description;
    expenseForm.account_id = data.account_id;
    expenseForm.post('/expenses', { preserveScroll: true, onSuccess });
};
</script>

<template>
    <Head title="Calendar" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="px-4 pt-4 sm:px-8 sm:pt-6">
            <SectionTabs
                :tabs="[{ title: 'Overview', href: '/dashboard' }, { title: 'History', href: '/history' }, { title: 'Calendar', href: '/calendar' }]"
            />
        </div>

        <div
            class="flex h-full flex-1 flex-col gap-4 overflow-x-hidden p-4 pb-24 sm:gap-6 sm:p-8 md:pb-8"
        >
            <!-- Header -->
            <div
                class="surface-card animate-fade-up stagger-1 relative overflow-hidden p-4 sm:p-6"
            >
                <div
                    class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex-1">
                        <div class="mb-1 flex items-center gap-2">
                            <div
                                class="rounded-lg bg-primary/10 p-1 text-primary"
                            >
                                <CalendarDays class="h-3.5 w-3.5" />
                            </div>
                            <span
                                class="text-[10px] font-semibold text-muted-foreground"
                                >Planning</span
                            >
                        </div>
                        <h1
                            class="font-display text-2xl font-semibold sm:text-3xl"
                        >
                            Calendar
                        </h1>
                        <p
                            class="mt-1 max-w-xl text-xs leading-relaxed text-muted-foreground"
                        >
                            Visual overview of your transactions, bills, and
                            recurring events
                        </p>
                    </div>
                    <div
                        class="grid grid-cols-3 gap-2 text-[11px] sm:flex sm:items-center sm:gap-3"
                    >
                        <span
                            class="flex items-center gap-1.5 rounded-full border border-border/40 bg-muted/20 px-2.5 py-1 font-medium"
                        >
                            <span
                                class="h-2 w-2 rounded-full bg-primary"
                            ></span>
                            <span class="text-muted-foreground">In</span>
                            <span class="font-semibold">{{
                                formatAmount(monthIncome)
                            }}</span>
                        </span>
                        <span
                            class="flex items-center gap-1.5 rounded-full border border-border/40 bg-muted/20 px-2.5 py-1 font-medium"
                        >
                            <span
                                class="h-2 w-2 rounded-full bg-destructive"
                            ></span>
                            <span class="text-muted-foreground">Out</span>
                            <span class="font-semibold">{{
                                formatAmount(monthExpense)
                            }}</span>
                        </span>
                        <span
                            class="flex items-center gap-1.5 rounded-full border border-border/40 bg-muted/20 px-2.5 py-1 font-medium"
                        >
                            <span
                                class="h-2 w-2 rounded-full bg-primary"
                            ></span>
                            <span class="text-muted-foreground">Bills</span>
                            <span class="font-semibold">{{
                                formatAmount(monthBills)
                            }}</span>
                        </span>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Link
                        href="/wallets"
                        class="flex items-center gap-1 rounded-full border border-border/60 bg-muted/30 px-2.5 py-1 text-[10px] font-semibold transition-colors hover:bg-muted/60"
                        ><CreditCard class="h-3 w-3" /> Wallets
                        <ChevronRight class="h-2.5 w-2.5"
                    /></Link>
                    <Link
                        href="/bills"
                        class="flex items-center gap-1 rounded-full border border-border/60 bg-muted/30 px-2.5 py-1 text-[10px] font-semibold transition-colors hover:bg-muted/60"
                        ><CalendarClock class="h-3 w-3" /> Bills
                        <ChevronRight class="h-2.5 w-2.5"
                    /></Link>
                </div>
            </div>

            <div
                class="animate-fade-up stagger-2 grid gap-4 sm:gap-5 lg:grid-cols-3"
            >
                <!-- Calendar Grid -->
                <div class="surface-card p-3 sm:p-4 lg:col-span-2">
                    <div class="mb-3 flex items-center justify-between sm:mb-4">
                        <button
                            @click="prevMonth"
                            class="rounded-lg p-2 transition-colors hover:bg-muted/40"
                            aria-label="Previous month"
                        >
                            <ChevronLeft
                                class="h-4 w-4 text-muted-foreground"
                            />
                        </button>
                        <h3
                            class="text-sm font-semibold sm:text-base"
                        >
                            {{ currentMonth }}
                        </h3>
                        <button
                            @click="nextMonth"
                            class="rounded-lg p-2 transition-colors hover:bg-muted/40"
                            aria-label="Next month"
                        >
                            <ChevronRight
                                class="h-4 w-4 text-muted-foreground"
                            />
                        </button>
                    </div>
                    <div class="mb-1 grid grid-cols-7 gap-1">
                        <div
                            v-for="day in [
                                'Sun',
                                'Mon',
                                'Tue',
                                'Wed',
                                'Thu',
                                'Fri',
                                'Sat',
                            ]"
                            :key="day"
                            class="py-1 text-center text-[9px] font-medium text-muted-foreground sm:text-[10px]"
                        >
                            <span class="sm:hidden">{{ day.slice(0, 1) }}</span>
                            <span class="hidden sm:inline">{{ day }}</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-7 gap-1">
                        <div
                            v-for="i in firstDay"
                            :key="'e' + i"
                            class="min-h-13 sm:min-h-21"
                        ></div>
                        <button
                            v-for="day in calendarDays"
                            :key="day"
                            type="button"
                            @click="selectDay(day)"
                            class="relative flex min-h-13 flex-col rounded-xl p-1.5 text-left transition-colors duration-200 sm:min-h-21 sm:p-2"
                            :class="[
                                isToday(day)
                                    ? 'bg-primary/5 ring-2 ring-primary/50'
                                    : 'hover:bg-muted/40',
                                selectedDay === day
                                    ? 'bg-primary/10 ring-1 ring-primary/40'
                                    : '',
                            ]"
                        >
                            <span
                                class="text-[10px] font-semibold sm:text-xs"
                                :class="
                                    isToday(day)
                                        ? 'text-primary'
                                        : 'text-foreground'
                                "
                                >{{ day }}</span
                            >

                            <!-- Mobile: compact dots -->
                            <div
                                class="mt-auto flex flex-wrap gap-0.5 pt-1 sm:hidden"
                            >
                                <span
                                    v-for="event in getEventsForDay(day).slice(
                                        0,
                                        4,
                                    )"
                                    :key="event.id"
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="eventStyles(event.type).dot"
                                ></span>
                            </div>

                            <!-- Desktop: event chips -->
                            <div
                                class="mt-auto hidden w-full space-y-0.5 pt-1 sm:block"
                            >
                                <div
                                    v-for="event in getEventsForDay(day).slice(
                                        0,
                                        2,
                                    )"
                                    :key="event.id"
                                    class="truncate rounded px-1 py-0.5 text-[8px] leading-tight font-semibold"
                                    :class="eventStyles(event.type).chip"
                                >
                                    {{ eventStyles(event.type).sign
                                    }}{{ formatAmount(event.amount) }}
                                </div>
                                <div
                                    v-if="getEventsForDay(day).length > 2"
                                    class="text-center text-[8px] text-muted-foreground"
                                >
                                    +{{ getEventsForDay(day).length - 2 }} more
                                </div>
                            </div>
                        </button>
                    </div>
                    <div
                        class="mt-3 flex items-center gap-4 border-t border-border/40 pt-3 text-[10px] text-muted-foreground"
                    >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-2 w-2 rounded-full bg-primary"
                            ></span>
                            Income</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-2 w-2 rounded-full bg-destructive"
                            ></span>
                            Expense</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-2 w-2 rounded-full bg-primary"
                            ></span>
                            Bill due</span
                        >
                    </div>
                </div>

                <!-- Day Detail Sidebar -->
                <div class="surface-card p-4 sm:p-5">
                    <div v-if="selectedDay">
                        <div
                            class="mb-3 flex items-center justify-between gap-2"
                        >
                            <h3 class="text-sm font-semibold">
                                {{ formatSelectedDate }}
                            </h3>
                            <div class="flex items-center gap-1">
                                <button
                                    @click="openAddForSelectedDay"
                                    class="inline-flex items-center gap-1 rounded-full bg-primary px-2.5 py-1 text-[10px] font-semibold text-primary-foreground transition-colors hover:opacity-90 active:scale-95"
                                >
                                    <Plus class="h-3 w-3" /> Add
                                </button>
                                <button
                                    @click="selectedDay = null"
                                    class="rounded-full p-1 text-muted-foreground transition-colors hover:bg-muted/40"
                                    aria-label="Close day details"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                        <div v-if="selectedEvents.length" class="space-y-1.5">
                            <div
                                v-for="event in selectedEvents"
                                :key="event.id"
                                class="flex items-center justify-between rounded-xl px-3 py-2"
                                :class="eventStyles(event.type).row"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <div
                                        class="h-1.5 w-1.5 shrink-0 rounded-full"
                                        :class="eventStyles(event.type).dot"
                                    ></div>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-medium">
                                            {{ event.label }}
                                        </p>
                                        <p
                                            class="text-[10px] text-muted-foreground"
                                        >
                                            {{ event.category }}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="ml-2 shrink-0 font-mono text-xs font-semibold"
                                    :class="eventStyles(event.type).text"
                                >
                                    {{ eventStyles(event.type).sign
                                    }}{{ formatAmount(event.amount) }}
                                </span>
                            </div>
                        </div>
                        <div
                            v-else
                            class="flex flex-col items-center justify-center py-10 text-center"
                        >
                            <CalendarDays
                                class="mb-2 h-8 w-8 text-muted-foreground/30"
                            />
                            <p class="text-xs text-muted-foreground">
                                No transactions on this day
                            </p>
                        </div>
                    </div>
                    <div
                        v-else
                        class="flex h-full flex-col items-center justify-center py-10 text-center sm:py-12"
                    >
                        <div class="mb-2 rounded-full bg-muted/30 p-3">
                            <CalendarDays
                                class="h-7 w-7 text-muted-foreground/40"
                            />
                        </div>
                        <p class="text-xs font-medium text-muted-foreground">
                            Select a day to view details
                        </p>
                        <p class="mt-0.5 text-[10px] text-muted-foreground/70">
                            Tap a date in the calendar
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>

    <TransactionModal
        v-model:open="showAddModal"
        type="expense"
        title="Add Expense"
        :accounts="props.accounts"
        @submit="addExpense"
    />
</template>
