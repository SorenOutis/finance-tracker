<script setup lang="ts">
import { Head, useForm, router, Link, usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import {
    Plus,
    Trash2,
    ArrowUpRight,
    CalendarClock,
    CreditCard,
    ArrowDownRight,
    ChevronRight,
    ReceiptText,
    Inbox,
    Camera,
    X as XIcon,
} from 'lucide-vue-next';
import { computed, ref, onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import PullToRefresh from '@/components/PullToRefresh.vue';
import CardGridSkeleton from '@/components/Skeletons/CardGridSkeleton.vue';
import HeroHeaderSkeleton from '@/components/Skeletons/HeroHeaderSkeleton.vue';
import SwipeToDelete from '@/components/SwipeToDelete.vue';
import TransactionModal from '@/components/TransactionModal.vue';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface AccountRef {
    id: number;
    name: string;
    color?: string | null;
    type?: string;
}
interface ExpenseItem {
    id: number;
    amount: number;
    date: string;
    category: string | null;
    description: string | null;
    receipt_url: string | null;
    account: AccountRef | null;
}

interface Props {
    expenses: ExpenseItem[];
    accounts: { id: number; name: string; type: string }[];
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Expenses', href: '/expenses' },
];

const { isLoading } = usePageLoading(500);

const showAddModal = useStorage('expenses-add-modal', false);
const expandedReceipt = ref<number | null>(null);
const uploadingReceipt = ref<number | null>(null);

const { addToast } = useToast();

const getYYYYMMDD = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const expenseForm = useForm({
    amount: '',
    date: getYYYYMMDD(new Date()),
    category: '',
    description: '',
    account_id: '' as string | number,
});

const addExpense = (data: any) => {
    expenseForm.amount = data.amount;
    expenseForm.date = data.date;
    expenseForm.category = data.category;
    expenseForm.description = data.description;
    expenseForm.account_id = data.account_id;

    // If we have a receipt photo, use FormData
    if (data.receipt_photo) {
        const formData = new FormData();
        formData.append('amount', data.amount);
        formData.append('date', data.date);
        if (data.category) formData.append('category', data.category);
        if (data.description) formData.append('description', data.description);
        if (data.account_id)
            formData.append('account_id', String(data.account_id));
        formData.append('receipt_photo', data.receipt_photo);

        router.post('/expenses', formData, {
            onSuccess: () => {
                expenseForm.reset();
                expenseForm.date = getYYYYMMDD(new Date());
                showAddModal.value = false;
                addToast({
                    type: 'success',
                    title: 'Expense Added',
                    message: `₱${Number(data.amount).toLocaleString()} · ${data.category || 'Uncategorized'}`,
                });
            },
        });
    } else {
        expenseForm.post('/expenses', {
            onSuccess: () => {
                expenseForm.reset();
                expenseForm.date = getYYYYMMDD(new Date());
                showAddModal.value = false;
                addToast({
                    type: 'success',
                    title: 'Expense Added',
                    message: `₱${Number(data.amount).toLocaleString()} · ${data.category || 'Uncategorized'}`,
                });
            },
        });
    }
};

const deleteExpense = (id: number) => {
    if (!confirm('Delete this expense?')) return;
    router.delete(`/expenses/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Expense Removed',
                message: 'Transaction deleted',
            });
        },
    });
};

const uploadReceiptForExpense = (expenseId: number, file: File) => {
    uploadingReceipt.value = expenseId;
    const formData = new FormData();
    formData.append('receipt_photo', file);
    formData.append('_method', 'POST');

    router.post(`/expenses/${expenseId}/receipt`, formData, {
        preserveScroll: true,
        onFinish: () => {
            uploadingReceipt.value = null;
        },
    });
};

const deleteReceiptForExpense = (expenseId: number) => {
    if (!confirm('Remove receipt photo?')) return;
    router.delete(`/expenses/${expenseId}/receipt`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Receipt Removed',
                message: 'Photo deleted',
            });
        },
    });
};

const handleReceiptFileInput = (expenseId: number, e: Event) => {
    const input = e.target as HTMLInputElement;
    if (!input.files?.length) return;
    uploadReceiptForExpense(expenseId, input.files[0]);
    input.value = '';
};

const totalThisMonth = computed(() => {
    const now = new Date();
    return props.expenses
        .filter((e) => {
            const d = new Date(e.date);
            return (
                d.getFullYear() === now.getFullYear() &&
                d.getMonth() === now.getMonth()
            );
        })
        .reduce((s, e) => s + e.amount, 0);
});

const formatDate = (s: string) =>
    new Date(s).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

const refreshExpenses = () => {
    router.reload({ only: ['expenses', 'accounts'] });
};

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-expenses', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Welcome to Expenses',
        description:
            'This is where all your spending is tracked. Each card shows the amount, category, and wallet used.',
        targetSelector: '.tour-expenses-hero',
    },
    {
        title: 'Expense Cards',
        description:
            'Each expense displays the amount, date, receipt photo, and wallet. Swipe to delete on mobile or use the trash icon on desktop.',
        targetSelector: '.tour-expenses-grid',
    },
    {
        title: 'Add Expenses',
        description:
            'Tap the Add Expense button to log a new expense with amount, category, wallet, and even a receipt photo.',
    },
]);

onMounted(() => {
    if (!seenTour.value && !(page.props.auth?.user as any)?.is_onboarded) {
        tour.showOnboarding.value = true;
        setTimeout(tour.updateTooltipPosition, 300);
    }
});
</script>

<template>
    <Head title="Expenses" />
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
                @refresh="refreshExpenses"
                class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <!-- Header -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-expenses-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
                        tour.highlightClass(1),
                    ]"
                >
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
                                    <ReceiptText class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Spending</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-semibold tracking-tight text-foreground sm:text-2xl"
                            >
                                My <span class="text-primary">Expenses</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                <span class="font-bold text-foreground">{{
                                    expenses.length
                                }}</span>
                                entries logged ·
                                <span class="font-bold text-foreground">{{
                                    formatCurrency(totalThisMonth)
                                }}</span>
                                spent this month.
                            </p>
                        </div>

                        <div class="flex flex-shrink-0 items-center gap-3">
                            <button
                                @click="showAddModal = true"
                                class="group flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            >
                                <Plus
                                    class="h-3.5 w-3.5 transition-transform group-hover:rotate-90"
                                />
                                Add Expense
                            </button>
                        </div>
                    </div>

                    <!-- Quick links -->
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Link
                            href="/wallets"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-colors hover:bg-muted/60"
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
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-colors hover:bg-muted/60"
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
                            href="/incomes"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-colors hover:bg-muted/60"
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

                <!-- Expenses Grid -->
                <div
                    v-if="expenses.length"
                    :class="[
                        'animate-fade-up stagger-3 tour-expenses-grid grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3',
                        tour.highlightClass(2),
                    ]"
                >
                    <div
                        v-for="expense in expenses"
                        :key="expense.id"
                        class="flex flex-col"
                    >
                        <SwipeToDelete
                            @delete="deleteExpense(expense.id)"
                            confirm-label="Delete?"
                        >
                            <div
                                class="group relative overflow-hidden rounded-[18px] p-3 text-white shadow-lg transition-colors duration-300 hover:-translate-y-1 hover:shadow-xl sm:rounded-[24px] sm:p-5"
                                :style="{
                                    background: `linear-gradient(135deg, ${expense.account?.color || '#b93a36'}, #7f2420)`,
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
                                            <ArrowUpRight
                                                class="h-3.5 w-3.5 sm:h-5 sm:w-5"
                                            />
                                        </div>
                                        <div class="min-w-0">
                                            <h3
                                                class="truncate text-xs font-bold sm:text-base"
                                            >
                                                {{
                                                    expense.category ||
                                                    'Expense'
                                                }}
                                            </h3>
                                            <p
                                                class="truncate text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[10px]"
                                            >
                                                {{
                                                    expense.account?.name ||
                                                    'No Wallet'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        class="flex items-center gap-1 opacity-100 transition-colors md:opacity-0 md:group-hover:opacity-100"
                                    >
                                        <button
                                            @click="deleteExpense(expense.id)"
                                            class="rounded-lg p-1.5 transition-colors hover:bg-destructive/40"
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
                                            class="font-mono text-base font-semibold sm:text-2xl"
                                        >
                                            -{{
                                                formatCurrency(expense.amount)
                                            }}
                                        </span>
                                    </div>

                                    <!-- Receipt thumbnail -->
                                    <div
                                        v-if="expense.receipt_url"
                                        class="relative"
                                    >
                                        <button
                                            @click.stop="
                                                expandedReceipt =
                                                    expandedReceipt ===
                                                    expense.id
                                                        ? null
                                                        : expense.id
                                            "
                                            class="group/receipt relative w-full overflow-hidden rounded-xl border border-white/10 transition-colors"
                                        >
                                            <img
                                                :src="expense.receipt_url"
                                                alt="Receipt"
                                                class="h-20 w-full object-cover transition-colors group-hover/receipt:scale-105"
                                            />
                                            <div
                                                class="absolute inset-0 bg-gradient-to-t from-black/40 to-transparent"
                                            ></div>
                                            <div
                                                class="absolute bottom-1.5 left-2 flex items-center gap-1.5"
                                            >
                                                <Camera
                                                    class="h-3 w-3 text-white/80"
                                                />
                                                <span
                                                    class="text-[9px] font-bold text-white/80"
                                                    >Receipt</span
                                                >
                                            </div>
                                        </button>

                                        <!-- Expanded receipt preview -->
                                        <div
                                            v-if="
                                                expandedReceipt === expense.id
                                            "
                                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
                                            @click="expandedReceipt = null"
                                        >
                                            <div
                                                class="relative w-full max-w-2xl"
                                                @click.stop
                                            >
                                                <button
                                                    @click="
                                                        expandedReceipt = null
                                                    "
                                                    class="absolute -top-3 -right-3 z-10 rounded-full bg-black/60 p-1.5 text-white transition-colors hover:bg-black/80"
                                                >
                                                    <XIcon class="h-4 w-4" />
                                                </button>
                                                <img
                                                    :src="expense.receipt_url"
                                                    alt="Receipt full view"
                                                    class="w-full rounded-2xl shadow-2xl"
                                                />
                                                <div
                                                    class="mt-2 flex justify-end"
                                                >
                                                    <button
                                                        @click="
                                                            deleteReceiptForExpense(
                                                                expense.id,
                                                            )
                                                        "
                                                        class="flex items-center gap-1.5 rounded-lg bg-destructive/20 px-3 py-1.5 text-[10px] font-bold text-destructive transition-colors hover:bg-destructive/30"
                                                    >
                                                        Remove Photo
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Upload receipt button (when no receipt) -->
                                    <div v-else class="pt-1">
                                        <label
                                            class="flex cursor-pointer items-center gap-1.5 transition-colors md:opacity-0 md:group-hover:opacity-100"
                                        >
                                            <Camera
                                                class="h-3 w-3 text-white/50"
                                            />
                                            <span
                                                class="text-[9px] font-semibold text-white/50 transition-colors hover:text-white/80"
                                            >
                                                {{
                                                    uploadingReceipt ===
                                                    expense.id
                                                        ? 'Uploading...'
                                                        : 'Attach receipt'
                                                }}
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                @change="
                                                    handleReceiptFileInput(
                                                        expense.id,
                                                        $event,
                                                    )
                                                "
                                                class="hidden"
                                                :disabled="
                                                    uploadingReceipt ===
                                                    expense.id
                                                "
                                            />
                                        </label>
                                    </div>

                                    <div
                                        class="flex flex-col gap-1 border-t border-white/10 pt-3 sm:pt-4"
                                    >
                                        <span
                                            class="text-[8px] font-bold tracking-wider uppercase opacity-70 sm:text-[9px]"
                                            >Date</span
                                        >
                                        <span
                                            class="text-[10px] font-bold sm:text-xs"
                                            >{{
                                                formatDate(expense.date)
                                            }}</span
                                        >
                                        <p
                                            v-if="expense.description"
                                            class="mt-0.5 truncate text-[10px] opacity-80 sm:text-xs"
                                        >
                                            {{ expense.description }}
                                        </p>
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
                        <Inbox class="h-10 w-10 text-muted-foreground/30" />
                    </div>
                    <h3 class="mb-1 text-lg font-bold text-foreground">
                        No expenses yet
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">
                        Log your first expense to start tracking your spending.
                    </p>
                    <button
                        @click="showAddModal = true"
                        class="flex items-center gap-2 rounded-2xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                    >
                        <Plus class="h-4 w-4" /> Add Expense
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

    <TransactionModal
        v-model:open="showAddModal"
        type="expense"
        title="Add Expense"
        :accounts="accounts"
        @submit="addExpense"
    />
</template>
