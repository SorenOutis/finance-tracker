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
    TrendingUp,
    CreditCard,
    ChevronRight,
    ReceiptText,
} from 'lucide-vue-next';
import { ref, onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import RecurringEntryModal from '@/components/RecurringEntryModal.vue';
import CardGridSkeleton from '@/components/Skeletons/CardGridSkeleton.vue';
import HeroHeaderSkeleton from '@/components/Skeletons/HeroHeaderSkeleton.vue';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';

import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface IncomeItem {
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
    incomes: IncomeItem[];
}

defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Income', href: '/incomes' }];

const { isLoading } = usePageLoading(500);

const { addToast } = useToast();

const showAddModal = useStorage('incomes-add-modal', false);
const showEditModal = ref(false);
const editingIncome = ref<IncomeItem | null>(null);

const getYYYYMMDD = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const incomeForm = useForm({
    name: '',
    amount: '',
    type: 'income',
    category: '',
    description: '',
    frequency: 'monthly',
    next_due_date: getYYYYMMDD(new Date()),
    color: '#10b981',
});

const editForm = useForm({
    name: '',
    amount: '',
    type: 'income',
    category: '',
    description: '',
    frequency: 'monthly',
    next_due_date: '',
    is_active: true,
    color: '#10b981',
});

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-incomes', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Welcome to Incomes',
        description:
            'Manage all your recurring income sources here. Each card shows the amount, frequency, and next payout date.',
        targetSelector: '.tour-incomes-hero',
    },
    {
        title: 'Income Cards',
        description:
            'Each income source displays the amount, frequency, and next payout date. Edit or delete using the icons on hover.',
        targetSelector: '.tour-incomes-grid',
    },
    {
        title: 'Add Income',
        description:
            'Tap the Add Income button to create a new recurring income source like salary, freelance, or investments.',
    },
]);

onMounted(() => {
    if (!seenTour.value && !(page.props.auth?.user as any)?.is_onboarded) {
        tour.showOnboarding.value = true;
        setTimeout(tour.updateTooltipPosition, 300);
    }
});

const addIncome = (data: any) => {
    incomeForm.name = data.name;
    incomeForm.amount = data.amount;
    incomeForm.type = data.type;
    incomeForm.category = data.category;
    incomeForm.description = data.description;
    incomeForm.frequency = data.frequency;
    incomeForm.next_due_date = data.next_due_date;
    incomeForm.color = data.color;

    if (!incomeForm.name || !incomeForm.amount) return;
    incomeForm.post('/recurring-transactions', {
        onSuccess: () => {
            incomeForm.reset();
            showAddModal.value = false;
            addToast({
                type: 'success',
                title: 'Income Source Added',
                message: `${data.name} · ₱${Number(data.amount).toLocaleString()}`,
            });
        },
    });
};

const openEdit = (income: IncomeItem) => {
    editingIncome.value = income;
    editForm.name = income.name;
    editForm.amount = income.amount.toString();
    editForm.type = income.type;
    editForm.category = income.category || '';
    editForm.description = income.description || '';
    editForm.frequency = income.frequency;
    editForm.next_due_date = income.next_due_date;
    editForm.is_active = income.is_active;
    editForm.color = income.color || '#10b981';
    showEditModal.value = true;
};

const updateIncome = (data: any) => {
    if (!editingIncome.value) return;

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
    editForm.patch(`/recurring-transactions/${editingIncome.value.id}`, {
        onSuccess: () => {
            showEditModal.value = false;
            editingIncome.value = null;
            addToast({
                type: 'success',
                title: 'Income Source Updated',
                message: data.name,
            });
        },
    });
};

const deleteIncome = (id: number) => {
    if (confirm('Delete this recurring income?')) {
        router.delete(`/recurring-transactions/${id}`, {
            preserveScroll: true,
            onSuccess: () => {
                addToast({
                    type: 'info',
                    title: 'Income Deleted',
                    message: 'Recurring income removed',
                });
            },
        });
    }
};

const getStatusLabel = (income: IncomeItem) => {
    if (!income.is_active) return 'Inactive';
    return 'Active';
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
</script>

<template>
    <Head title="Incomes" />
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
            <div
                class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <!-- Header Section (Compact Hero) -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-incomes-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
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
                                    <TrendingUp class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Earnings</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-black tracking-tight text-foreground sm:text-2xl"
                            >
                                My <span class="text-primary">Incomes</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                You have
                                <span class="font-bold text-foreground">{{
                                    incomes.filter((i) => i.is_active).length
                                }}</span>
                                active income sources totaling
                                <span class="font-bold text-foreground">{{
                                    formatCurrency(
                                        incomes
                                            .filter(
                                                (i) =>
                                                    i.is_active &&
                                                    i.frequency === 'monthly',
                                            )
                                            .reduce(
                                                (acc, i) => acc + i.amount,
                                                0,
                                            ),
                                    )
                                }}</span>
                                per month.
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
                                Add Income
                            </button>
                        </div>
                    </div>

                    <!-- Quick links: Wallets, Bills, Expenses -->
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
                            href="/bills"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-all hover:bg-muted/60"
                        >
                            <CalendarClock
                                class="h-3.5 w-3.5 text-muted-foreground"
                            />
                            <span>Bills</span>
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
                    </div>
                </div>

                <!-- Incomes Grid -->
                <div
                    v-if="incomes.length"
                    :class="[
                        'animate-fade-up stagger-3 tour-incomes-grid grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3',
                        tour.highlightClass(2),
                    ]"
                >
                    <div
                        v-for="income in incomes"
                        :key="income.id"
                        class="group relative overflow-hidden rounded-[18px] p-3 text-white shadow-lg transition-all duration-300 hover:-translate-y-1 hover:shadow-xl sm:rounded-[24px] sm:p-5"
                        :style="{
                            background: simpleGradient(income.color, '#10b981'),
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
                                    <Wallet class="h-3.5 w-3.5 sm:h-5 sm:w-5" />
                                </div>
                                <div class="min-w-0">
                                    <h3
                                        class="truncate text-xs font-bold sm:text-base"
                                    >
                                        {{ income.name }}
                                    </h3>
                                    <p
                                        class="truncate text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[10px]"
                                    >
                                        {{ income.category || 'No Category' }}
                                    </p>
                                </div>
                            </div>
                            <div
                                class="flex items-center gap-1 opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"
                            >
                                <button
                                    @click="openEdit(income)"
                                    class="rounded-lg p-1.5 transition-colors hover:bg-white/20"
                                >
                                    <Pencil class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    @click="deleteIncome(income.id)"
                                    class="rounded-lg p-1.5 transition-colors hover:bg-red-500/40"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="space-y-3 sm:space-y-4">
                            <div class="flex flex-wrap items-baseline gap-1">
                                <span
                                    class="font-mono text-base font-black sm:text-2xl"
                                >
                                    +{{ formatCurrency(income.amount) }}
                                </span>
                                <span
                                    class="text-[8px] font-bold tracking-widest uppercase opacity-70 sm:text-[10px]"
                                    >/ {{ income.frequency }}</span
                                >
                            </div>

                            <div
                                class="flex flex-col gap-2 border-t border-white/10 pt-3 sm:flex-row sm:items-center sm:justify-between sm:pt-4"
                            >
                                <div class="flex flex-col">
                                    <span
                                        class="mb-0.5 text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[9px]"
                                        >Next Payout</span
                                    >
                                    <span
                                        class="flex items-center gap-1 text-[10px] font-bold sm:gap-1.5 sm:text-xs"
                                    >
                                        <Clock
                                            class="h-2.5 w-2.5 sm:h-3 sm:w-3"
                                        />
                                        {{ formatDate(income.next_due_date) }}
                                    </span>
                                </div>
                                <span
                                    class="inline-flex items-center self-start rounded-full bg-white/20 px-1.5 py-0.5 text-[8px] font-bold sm:self-auto sm:px-2.5 sm:py-1 sm:text-[10px]"
                                >
                                    {{ getStatusLabel(income) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Empty state -->
                <div
                    v-else
                    class="animate-fade-up stagger-3 flex flex-col items-center justify-center py-20"
                >
                    <div class="mb-4 rounded-full bg-muted/30 p-4">
                        <Wallet class="h-10 w-10 text-muted-foreground/30" />
                    </div>
                    <h3 class="mb-1 text-lg font-bold text-foreground">
                        No incomes yet
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">
                        Add your first recurring income source.
                    </p>
                    <button
                        @click="showAddModal = true"
                        class="flex items-center gap-2 rounded-2xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90 active:scale-[0.98]"
                    >
                        <Plus class="h-4 w-4" /> Add Income
                    </button>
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

    <RecurringEntryModal
        v-model:open="showAddModal"
        title="Create Income"
        fixedType="income"
        @submit="addIncome"
    />

    <RecurringEntryModal
        v-model:open="showEditModal"
        title="Save Changes"
        fixedType="income"
        :initialData="(editingIncome as any) || {}"
        @submit="updateIncome"
    />
</template>
