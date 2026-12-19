<script setup lang="ts">
import { Head, useForm, router, Link, usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import {
    Plus,
    Trash2,
    Pencil,
    CalendarClock,
    Clock,
    Wallet,
    CreditCard,
    ArrowDownRight,
    ChevronRight,
    ReceiptText,
} from 'lucide-vue-next';
import { ref, onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import PullToRefresh from '@/components/PullToRefresh.vue';
import RecurringEntryModal from '@/components/RecurringEntryModal.vue';
import CardGridSkeleton from '@/components/Skeletons/CardGridSkeleton.vue';
import HeroHeaderSkeleton from '@/components/Skeletons/HeroHeaderSkeleton.vue';
import SwipeToDelete from '@/components/SwipeToDelete.vue';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';

import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface BillItem {
    id: number;
    name: string;
    amount: number;
    type: 'income' | 'expense';
    category: string | null;
    description: string | null;
    frequency: 'weekly' | 'monthly' | 'yearly';
    next_due_date: string;
    is_active: boolean;
    color: string | null;
}

interface Props {
    bills: BillItem[];
}

defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bills', href: '/bills' }];

const { isLoading } = usePageLoading(500);

const { addToast } = useToast();

const showAddModal = useStorage('bills-add-modal', false);
const showEditModal = ref(false);
const editingBill = ref<BillItem | null>(null);

const getYYYYMMDD = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const billForm = useForm({
    name: '',
    amount: '',
    type: 'expense',
    category: '',
    description: '',
    frequency: 'monthly',
    next_due_date: getYYYYMMDD(new Date()),
    color: '#3b82f6',
});

const editForm = useForm({
    name: '',
    amount: '',
    type: 'expense',
    category: '',
    description: '',
    frequency: 'monthly',
    next_due_date: '',
    is_active: true,
    color: '#3b82f6',
});

const addBill = (data: any) => {
    billForm.name = data.name;
    billForm.amount = data.amount;
    billForm.type = data.type;
    billForm.category = data.category;
    billForm.description = data.description;
    billForm.frequency = data.frequency;
    billForm.next_due_date = data.next_due_date;
    billForm.color = data.color;

    if (!billForm.name || !billForm.amount) return;
    billForm.post('/recurring-transactions', {
        onSuccess: () => {
            billForm.reset();
            showAddModal.value = false;
            addToast({
                type: 'success',
                title: 'Bill Created',
                message: `${data.name} · ₱${Number(data.amount).toLocaleString()}`,
            });
        },
    });
};

const openEdit = (bill: BillItem) => {
    editingBill.value = bill;
    editForm.name = bill.name;
    editForm.amount = bill.amount.toString();
    editForm.type = bill.type;
    editForm.category = bill.category || '';
    editForm.description = bill.description || '';
    editForm.frequency = bill.frequency;
    editForm.next_due_date = bill.next_due_date;
    editForm.is_active = bill.is_active;
    editForm.color = bill.color || '#3b82f6';
    showEditModal.value = true;
};

const updateBill = (data: any) => {
    if (!editingBill.value) return;

    editForm.name = data.name;
    editForm.amount = data.amount;
    editForm.type = data.type;
    editForm.category = data.category;
    editForm.description = data.description;
    editForm.frequency = data.frequency;
    editForm.next_due_date = data.next_due_date;
    editForm.is_active = data.is_active;
    editForm.color = data.color;

    if (!editForm.name) return;
    editForm.patch(`/recurring-transactions/${editingBill.value.id}`, {
        onSuccess: () => {
            showEditModal.value = false;
            editingBill.value = null;
            addToast({
                type: 'success',
                title: 'Bill Updated',
                message: data.name,
            });
        },
    });
};

const deleteBill = (id: number) => {
    if (confirm('Delete this recurring bill?')) {
        router.delete(`/recurring-transactions/${id}`, {
            preserveScroll: true,
            onSuccess: () => {
                addToast({
                    type: 'info',
                    title: 'Bill Deleted',
                    message: 'Recurring bill removed',
                });
            },
        });
    }
};

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-bills', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Welcome to Bills',
        description:
            'Track all your recurring payments here. Each bill card shows the amount, frequency, and due date status.',
        targetSelector: '.tour-bills-hero',
    },
    {
        title: 'Bill Cards',
        description:
            'Each bill displays the amount, frequency, and due date. Overdue and upcoming bills are color-coded for easy scanning.',
        targetSelector: '.tour-bills-grid',
    },
    {
        title: 'Add Bills',
        description:
            'Tap the Add Bill button to create a new recurring payment like rent, subscriptions, or utilities.',
    },
]);

onMounted(() => {
    if (!seenTour.value && !(page.props.auth?.user as any)?.is_onboarded) {
        tour.showOnboarding.value = true;
        setTimeout(tour.updateTooltipPosition, 300);
    }
});

const getStatusLabel = (bill: BillItem) => {
    if (!bill.is_active) return 'Inactive';
    const due = new Date(bill.next_due_date);
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const diff = Math.ceil(
        (due.getTime() - today.getTime()) / (1000 * 60 * 60 * 24),
    );

    if (diff < 0) return 'Overdue';
    if (diff === 0) return 'Due today';
    if (diff === 1) return 'Due tomorrow';
    return `In ${diff} days`;
};

const formatDate = (dateStr: string) => {
    if (!dateStr) return '';
    return new Date(dateStr).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const simpleGradient = (color: string | null, def: string) => {
    const b = color || def;
    return `linear-gradient(135deg, ${b} 0%, ${b}CC 50%, ${b}99 100%)`;
};

const refreshBills = () => {
    router.reload({ only: ['bills'] });
};
</script>

<template>
    <Head title="Bills" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <div
                class="flex h-full flex-1 flex-col gap-5 p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <HeroHeaderSkeleton />
                <CardGridSkeleton :count="6" />
            </div>
        </template>
        <template v-else>
            <PullToRefresh
                @refresh="refreshBills"
                class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <!-- Header Section (Compact Hero) -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-bills-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
                        tour.highlightClass(1),
                    ]"
                >
                    <!-- Background abstract shapes -->
                    <div
                        class="pointer-events-none absolute -top-12 -right-12 h-32 w-32 rounded-full bg-primary/5 blur-2xl"
                    ></div>
                    <div
                        class="pointer-events-none absolute -bottom-12 -left-12 h-32 w-32 rounded-full bg-secondary/5 blur-2xl"
                    ></div>

                    <div
                        class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                    >
                        <div class="flex-1">
                            <div class="mb-1 flex items-center gap-2">
                                <div
                                    class="rounded-lg bg-primary/10 p-1 text-primary"
                                >
                                    <CalendarClock class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Recurring</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-black tracking-tight text-foreground sm:text-2xl"
                            >
                                My <span class="text-primary">Bills</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                You have
                                <span class="font-bold text-foreground">{{
                                    bills.filter(
                                        (b) =>
                                            b.type === 'expense' && b.is_active,
                                    ).length
                                }}</span>
                                upcoming bills this month totaling
                                <span class="font-bold text-foreground">{{
                                    formatCurrency(
                                        bills
                                            .filter(
                                                (b) =>
                                                    b.type === 'expense' &&
                                                    b.is_active &&
                                                    b.frequency === 'monthly',
                                            )
                                            .reduce(
                                                (acc, b) => acc + b.amount,
                                                0,
                                            ),
                                    )
                                }}</span
                                >.
                            </p>
                        </div>

                        <div class="flex flex-shrink-0 items-center gap-3">
                            <button
                                @click="showAddModal = true"
                                class="group flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90 active:scale-[0.98]"
                            >
                                <Plus
                                    class="h-3.5 w-3.5 transition-transform group-hover:rotate-90"
                                />
                                Add Bill
                            </button>
                        </div>
                    </div>

                    <!-- Quick links: Wallets, Expenses, Income -->
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Link
                            href="/wallets"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-all hover:bg-muted/60"
                        >
                            <CreditCard
                                class="h-3.5 w-3.5 text-muted-foreground"
                            />
                            <span>Wallets</span>
                            <ChevronRight
                                class="h-3 w-3 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            />
                        </Link>
                        <Link
                            href="/expenses"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-all hover:bg-muted/60"
                        >
                            <ReceiptText
                                class="h-3.5 w-3.5 text-muted-foreground"
                            />
                            <span>Expenses</span>
                            <ChevronRight
                                class="h-3 w-3 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            />
                        </Link>
                        <Link
                            href="/incomes"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-all hover:bg-muted/60"
                        >
                            <ArrowDownRight
                                class="h-3.5 w-3.5 text-muted-foreground"
                            />
                            <span>Income</span>
                            <ChevronRight
                                class="h-3 w-3 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            />
                        </Link>
                    </div>
                </div>

                <!-- Bills Grid -->
                <div
                    v-if="bills.length"
                    :class="[
                        'animate-fade-up stagger-3 tour-bills-grid grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3',
                        tour.highlightClass(2),
                    ]"
                >
                    <div
                        v-for="bill in bills"
                        :key="bill.id"
                        class="flex flex-col"
                    >
                        <SwipeToDelete
                            @delete="deleteBill(bill.id)"
                            confirm-label="Delete?"
                        >
                            <div
                                class="group relative overflow-hidden rounded-[18px] p-3 text-white shadow-lg transition-all duration-300 hover:-translate-y-1 hover:shadow-xl sm:rounded-[24px] sm:p-5"
                                :style="{
                                    background: simpleGradient(
                                        bill.color,
                                        '#ef4444',
                                    ),
                                }"
                            >
                                <div
                                    class="mb-3 flex items-start justify-between sm:mb-4"
                                >
                                    <div
                                        class="flex min-w-0 items-center gap-2 sm:gap-3"
                                    >
                                        <div
                                            class="flex-shrink-0 rounded-lg bg-white/20 p-1.5 sm:rounded-xl sm:p-2.5"
                                        >
                                            <component
                                                :is="
                                                    bill.type === 'income'
                                                        ? Wallet
                                                        : CalendarClock
                                                "
                                                class="h-3.5 w-3.5 sm:h-5 sm:w-5"
                                            />
                                        </div>
                                        <div class="min-w-0">
                                            <h3
                                                class="truncate text-xs font-bold sm:text-base"
                                            >
                                                {{ bill.name }}
                                            </h3>
                                            <p
                                                class="truncate text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[10px]"
                                            >
                                                {{
                                                    bill.category ||
                                                    'No Category'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        class="flex items-center gap-1 opacity-100 transition-all md:opacity-0 md:group-hover:opacity-100"
                                    >
                                        <button
                                            @click="openEdit(bill)"
                                            class="rounded-lg p-1.5 transition-colors hover:bg-white/20"
                                        >
                                            <Pencil class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            @click="deleteBill(bill.id)"
                                            class="rounded-lg p-1.5 transition-colors hover:bg-red-500/40"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>

                                <div class="space-y-3 sm:space-y-4">
                                    <div
                                        class="flex flex-wrap items-baseline gap-1"
                                    >
                                        <span
                                            class="font-mono text-base font-black sm:text-2xl"
                                        >
                                            {{
                                                bill.type === 'income'
                                                    ? '+'
                                                    : '-'
                                            }}{{ formatCurrency(bill.amount) }}
                                        </span>
                                        <span
                                            class="text-[8px] font-bold tracking-widest uppercase opacity-70 sm:text-[10px]"
                                            >/ {{ bill.frequency }}</span
                                        >
                                    </div>

                                    <div
                                        class="flex flex-col gap-2 border-t border-white/10 pt-3 sm:flex-row sm:items-center sm:justify-between sm:pt-4"
                                    >
                                        <div class="flex flex-col">
                                            <span
                                                class="mb-0.5 text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[9px]"
                                                >Next Due</span
                                            >
                                            <span
                                                class="flex items-center gap-1 text-[10px] font-bold sm:gap-1.5 sm:text-xs"
                                            >
                                                <Clock
                                                    class="h-2.5 w-2.5 sm:h-3 sm:w-3"
                                                />
                                                {{
                                                    formatDate(
                                                        bill.next_due_date,
                                                    )
                                                }}
                                            </span>
                                        </div>
                                        <span
                                            class="inline-flex items-center self-start rounded-full bg-white/20 px-1.5 py-0.5 text-[8px] font-bold sm:self-auto sm:px-2.5 sm:py-1 sm:text-[10px]"
                                        >
                                            {{ getStatusLabel(bill) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </SwipeToDelete>
                    </div>
                </div>

                <!-- Empty state -->
                <div
                    v-else
                    class="animate-fade-up stagger-3 flex flex-col items-center justify-center py-20"
                >
                    <div class="mb-4 rounded-full bg-muted/30 p-4">
                        <CalendarClock
                            class="h-10 w-10 text-muted-foreground/30"
                        />
                    </div>
                    <h3 class="mb-1 text-lg font-bold text-foreground">
                        No bills yet
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">
                        Add your first recurring payment to stay on top of your
                        finances.
                    </p>
                    <button
                        @click="showAddModal = true"
                        class="flex items-center gap-2 rounded-2xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90 active:scale-[0.98]"
                    >
                        <Plus class="h-4 w-4" /> Add Bill
                    </button>
                </div>
            </PullToRefresh>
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

    <RecurringEntryModal
        v-model:open="showAddModal"
        title="Create Bill"
        fixedType="expense"
        @submit="addBill"
    />

    <RecurringEntryModal
        v-model:open="showEditModal"
        title="Save Changes"
        fixedType="expense"
        :initialData="(editingBill as any) || {}"
        @submit="updateBill"
    />
</template>
