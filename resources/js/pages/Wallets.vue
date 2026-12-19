<script setup lang="ts">
import { Head, useForm, router, Link, usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import {
    CreditCard,
    Plus,
    Trash2,
    Pencil,
    Wallet,
    Smartphone,
    Landmark,
    Coins,
    Bitcoin,
    MoreHorizontal,
    ArrowDownRight,
    ArrowUpRight,
    CalendarClock,
    ChevronRight,
    ReceiptText,
} from 'lucide-vue-next';
import { ref, onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import WalletsSkeleton from '@/components/Skeletons/WalletsSkeleton.vue';
import TransactionModal from '@/components/TransactionModal.vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import WalletEntryModal from '@/components/WalletEntryModal.vue';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface AccountItem {
    id: number;
    name: string;
    type: string;
    color: string | null;
    initial_balance: number;
    credit_limit: number | null;
    currency: string;
    last4: string | null;
    holder_name: string | null;
    balance: number;
    month_income: number;
    month_expense: number;
}

interface Props {
    accounts: AccountItem[];
    totalBalance: number;
}

defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Wallets', href: '/wallets' }];

const { isLoading } = usePageLoading(500);

const showAddModal = useStorage('wallets-add-modal', false);
const showEditModal = ref(false);
const showDeleteModal = ref(false);
const showIncomeModal = ref(false);
const showExpenseModal = ref(false);
const editingAccount = ref<AccountItem | null>(null);
const accountToDelete = ref<AccountItem | null>(null);
const selectedAccountForTransaction = ref<AccountItem | null>(null);

const getYYYYMMDD = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const incomeForm = useForm({
    amount: '',
    date: getYYYYMMDD(new Date()),
    category: '',
    description: '',
    account_id: '' as string | number,
});

const expenseForm = useForm({
    amount: '',
    date: getYYYYMMDD(new Date()),
    category: '',
    description: '',
    account_id: '' as string | number,
});

const accountForm = useForm({
    name: '',
    type: 'cash',
    color: '',
    initial_balance: '0',
    credit_limit: '',
    currency: 'PHP',
    last4: '',
    holder_name: '',
});

const { addToast } = useToast();

const editForm = useForm({
    name: '',
    type: 'cash',
    color: '',
    initial_balance: '0',
    credit_limit: '',
    currency: 'PHP',
    last4: '',
    holder_name: '',
});

const accountTypes = [
    { value: 'cash', label: 'Cash', icon: Coins },
    { value: 'gcash', label: 'GCash', icon: Smartphone },
    { value: 'maya', label: 'Maya', icon: Smartphone },
    { value: 'paypal', label: 'PayPal', icon: Wallet },
    { value: 'bank', label: 'Bank', icon: Landmark },
    { value: 'credit_card', label: 'Credit Card', icon: CreditCard },
    { value: 'crypto', label: 'Crypto', icon: Bitcoin },
    { value: 'other', label: 'Other', icon: MoreHorizontal },
];

const defaultColors: Record<string, string> = {
    gcash: '#0f6b52',
    maya: '#0f6b52',
    paypal: '#55605b',
    bank: '#55605b',
    cash: '#55605b',
    credit_card: '#2f3834',
    crypto: '#55605b',
    other: '#0f6b52',
};

const getCardGradient = (type: string, color: string | null) => {
    const base = color || defaultColors[type] || '#0f6b52';
    return `linear-gradient(135deg, ${base} 0%, ${base}CC 50%, ${base}99 100%)`;
};

const getTypeIcon = (type: string) => {
    return accountTypes.find((t) => t.value === type)?.icon || Wallet;
};

const getTypeLabel = (type: string) => {
    return accountTypes.find((t) => t.value === type)?.label || type;
};

const addAccount = (data: any) => {
    accountForm.name = data.name;
    accountForm.type = data.type;
    accountForm.color = data.color;
    accountForm.initial_balance = data.initial_balance;
    accountForm.credit_limit = data.credit_limit;
    accountForm.last4 = data.last4;
    accountForm.holder_name = data.holder_name;

    if (!accountForm.name) return;
    accountForm.post('/accounts', {
        onSuccess: () => {
            accountForm.reset();
            showAddModal.value = false;
            addToast({
                type: 'success',
                title: 'Wallet Created',
                message: data.name,
            });
        },
    });
};

const openEdit = (account: AccountItem) => {
    editingAccount.value = account;
    editForm.name = account.name;
    editForm.type = account.type;
    editForm.color = account.color || defaultColors[account.type] || '#0f6b52';
    editForm.initial_balance = account.initial_balance.toString();
    editForm.credit_limit = account.credit_limit?.toString() || '';
    editForm.currency = account.currency;
    editForm.last4 = account.last4 || '';
    editForm.holder_name = account.holder_name || '';
    showEditModal.value = true;
};

const updateAccount = (data: any) => {
    if (!editingAccount.value) return;

    editForm.name = data.name;
    editForm.type = data.type;
    editForm.color = data.color;
    editForm.initial_balance = data.initial_balance;
    editForm.credit_limit = data.credit_limit;
    editForm.last4 = data.last4;
    editForm.holder_name = data.holder_name;

    if (!editForm.name) return;
    editForm.patch(`/accounts/${editingAccount.value.id}`, {
        onSuccess: () => {
            showEditModal.value = false;
            editingAccount.value = null;
            addToast({
                type: 'success',
                title: 'Wallet Updated',
                message: data.name,
            });
        },
    });
};

const deleteAccount = (account: AccountItem) => {
    accountToDelete.value = account;
    showDeleteModal.value = true;
};

const confirmDelete = () => {
    if (!accountToDelete.value) return;
    const { name: accountName } = accountToDelete.value;
    router.delete(`/accounts/${accountToDelete.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            accountToDelete.value = null;
            addToast({
                type: 'info',
                title: 'Wallet Deleted',
                message: accountName || 'Account removed',
            });
        },
    });
};

const openIncomeModal = (account: AccountItem) => {
    selectedAccountForTransaction.value = account;
    incomeForm.account_id = account.id;
    showIncomeModal.value = true;
};

const openExpenseModal = (account: AccountItem) => {
    selectedAccountForTransaction.value = account;
    expenseForm.account_id = account.id;
    showExpenseModal.value = true;
};

const addIncome = (data: any) => {
    incomeForm.amount = data.amount;
    incomeForm.date = data.date;
    incomeForm.category = data.category;
    incomeForm.description = data.description;
    incomeForm.account_id = data.account_id;
    incomeForm.post('/incomes', {
        onSuccess: () => {
            incomeForm.reset();
            incomeForm.date = getYYYYMMDD(new Date());
            showIncomeModal.value = false;
            addToast({
                type: 'success',
                title: 'Income Added',
                message: `₱${Number(data.amount).toLocaleString()} recorded`,
            });
        },
    });
};

const addExpense = (data: any) => {
    expenseForm.amount = data.amount;
    expenseForm.date = data.date;
    expenseForm.category = data.category;
    expenseForm.description = data.description;
    expenseForm.account_id = data.account_id;
    expenseForm.post('/expenses', {
        onSuccess: () => {
            expenseForm.reset();
            expenseForm.date = getYYYYMMDD(new Date());
            showExpenseModal.value = false;
            addToast({
                type: 'success',
                title: 'Expense Added',
                message: `₱${Number(data.amount).toLocaleString()} · ${data.category || 'Uncategorized'}`,
            });
        },
    });
};

// Onboarding
const page = usePage();
const seenTour = useStorage('seen-tour-wallets', false, sessionStorage);
const tour = useOnboarding([
    {
        title: 'Your Wallets',
        description:
            'Manage all your accounts in one place — GCash, Maya, bank accounts, credit cards, and more.',
        targetSelector: '.tour-wallets-hero',
    },
    {
        title: 'Wallet Cards',
        description:
            'Each wallet card shows your balance, account type, and monthly inflows/outflows at a glance.',
        targetSelector: '.tour-wallets-grid',
    },
    {
        title: 'Add Wallet',
        description:
            'Tap the Add Wallet button to connect a new account and track its balance and transactions.',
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
    <Head title="Wallets" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <div
                class="flex h-full flex-1 flex-col gap-5 p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <WalletsSkeleton />
            </div>
        </template>
        <template v-else>
            <div
                class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
            >
                <!-- Header Section (Compact Hero) -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-wallets-hero relative mb-1.5 overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:mb-2 sm:p-5',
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
                                    <Wallet class="h-3.5 w-3.5" />
                                </div>
                                <span
                                    class="font-sans text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                    >Finances</span
                                >
                            </div>
                            <h1
                                class="font-display text-xl font-semibold tracking-tight text-foreground sm:text-2xl"
                            >
                                My <span class="text-primary">Wallets</span>
                            </h1>
                            <p
                                class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                            >
                                Manage your payment accounts and keep track of
                                your
                                <span class="font-bold text-foreground">{{
                                    formatCurrency(totalBalance)
                                }}</span>
                                total balance.
                            </p>
                        </div>

                        <div class="flex flex-shrink-0 items-center gap-2">
                            <button
                                @click="showAddModal = true"
                                class="group flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            >
                                <Plus
                                    class="h-3.5 w-3.5 transition-transform group-hover:rotate-90"
                                />
                                Add Wallet
                            </button>
                        </div>
                    </div>

                    <!-- Quick links: Bills, Expenses, Income -->
                    <div class="mt-3 flex flex-wrap gap-2">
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
                            href="/expenses"
                            class="group flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/30 px-3 py-1.5 text-[11px] font-bold text-foreground transition-colors hover:bg-muted/60"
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

                <!-- Wallet Cards Grid -->
                <div
                    v-if="accounts.length"
                    :class="[
                        'animate-fade-up stagger-3 tour-wallets-grid grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3',
                        tour.highlightClass(2),
                    ]"
                >
                    <div
                        v-for="account in accounts"
                        :key="account.id"
                        class="group relative cursor-default overflow-hidden rounded-[16px] p-3 text-white shadow-lg transition-colors duration-300 hover:-translate-y-1 hover:scale-[1.02] hover:shadow-2xl sm:rounded-[20px] sm:p-6 sm:shadow-xl"
                        :style="{
                            background: getCardGradient(
                                account.type,
                                account.color,
                            ),
                        }"
                    >
                        <!-- Card pattern overlay -->
                        <div
                            class="pointer-events-none absolute inset-0 opacity-[0.07]"
                        >
                            <div
                                class="absolute top-4 right-4 h-32 w-32 rounded-full border-2 border-white"
                            ></div>
                            <div
                                class="absolute top-8 right-8 h-24 w-24 rounded-full border-2 border-white"
                            ></div>
                            <div
                                class="absolute -bottom-8 -left-8 h-40 w-40 rounded-full border-2 border-white"
                            ></div>
                        </div>

                        <!-- Card actions -->
                        <div
                            class="absolute top-4 right-4 z-20 flex items-center gap-1.5 opacity-100 transition-colors md:opacity-0 md:group-hover:opacity-100"
                        >
                            <button
                                @click.stop="openEdit(account)"
                                class="rounded-xl bg-white/20 p-2 text-white shadow-lg backdrop-blur-md transition-colors hover:bg-white/30 active:scale-95"
                                title="Edit Wallet"
                            >
                                <Pencil class="h-4 w-4" />
                            </button>
                            <button
                                @click.stop="deleteAccount(account)"
                                class="rounded-xl bg-white/20 p-2 text-white shadow-lg backdrop-blur-md transition-colors hover:bg-destructive/60 active:scale-95"
                                title="Delete Wallet"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </div>

                        <!-- Card content -->
                        <div class="relative z-10">
                            <!-- Name Header -->
                            <div
                                class="mb-3 flex items-center justify-between sm:mb-6"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="mb-0.5 truncate text-[8px] font-semibold tracking-wider uppercase opacity-60 sm:text-[10px]"
                                    >
                                        {{
                                            account.holder_name ||
                                            'Account Holder'
                                        }}
                                    </p>
                                    <h3
                                        class="truncate text-xs leading-none font-semibold tracking-tight sm:text-xl"
                                    >
                                        {{ account.name }}
                                    </h3>
                                </div>
                            </div>

                            <!-- Balance -->
                            <p
                                class="font-mono text-base leading-none font-semibold tracking-tight sm:text-3xl"
                            >
                                {{ formatCurrency(account.balance) }}
                            </p>

                            <!-- Type badge (below balance) -->
                            <div
                                class="mt-2 mb-1 flex items-center gap-1 opacity-90 sm:mt-4 sm:gap-1.5"
                            >
                                <div
                                    class="rounded-md bg-white/20 p-0.5 sm:p-1"
                                >
                                    <component
                                        :is="getTypeIcon(account.type)"
                                        class="h-2.5 w-2.5 sm:h-3 sm:w-3"
                                    />
                                </div>
                                <span
                                    class="text-[8px] font-bold tracking-wider uppercase sm:text-[10px]"
                                    >{{ getTypeLabel(account.type) }}</span
                                >
                                <span
                                    v-if="account.last4"
                                    class="ml-1 font-mono text-[8px] opacity-70 sm:ml-2 sm:text-[10px]"
                                    >•••• {{ account.last4 }}</span
                                >
                            </div>

                            <!-- Credit limit indicator -->
                            <div v-if="account.credit_limit" class="mt-4">
                                <div
                                    class="mb-1.5 flex justify-between text-[10px] font-semibold opacity-80"
                                >
                                    <span>Credit Usage</span>
                                    <span
                                        >{{
                                            formatCurrency(account.credit_limit)
                                        }}
                                        limit</span
                                    >
                                </div>
                                <div
                                    class="h-1.5 overflow-hidden rounded-full bg-white/20"
                                >
                                    <div
                                        class="h-full rounded-full bg-white/60 transition-colors"
                                        :style="{
                                            width:
                                                Math.min(
                                                    100,
                                                    (Math.abs(account.balance) /
                                                        account.credit_limit) *
                                                        100,
                                                ) + '%',
                                        }"
                                    ></div>
                                </div>
                            </div>

                            <!-- Monthly in/out chips -->
                            <div
                                class="mt-3 flex flex-col gap-2 border-t border-white/15 pt-3 sm:mt-5 sm:flex-row sm:items-center sm:justify-between sm:pt-4"
                            >
                                <div
                                    class="flex flex-wrap items-center gap-1 sm:gap-2"
                                >
                                    <span
                                        class="inline-flex items-center gap-0.5 rounded-full bg-white/15 px-1.5 py-0.5 text-[8px] font-bold sm:gap-1 sm:px-2.5 sm:py-1 sm:text-[10px]"
                                    >
                                        <ArrowDownRight
                                            class="h-2 w-2 sm:h-2.5 sm:w-2.5"
                                        />
                                        {{
                                            formatCurrency(account.month_income)
                                        }}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-0.5 rounded-full bg-white/15 px-1.5 py-0.5 text-[8px] font-bold sm:gap-1 sm:px-2.5 sm:py-1 sm:text-[10px]"
                                    >
                                        <ArrowUpRight
                                            class="h-2 w-2 sm:h-2.5 sm:w-2.5"
                                        />
                                        {{
                                            formatCurrency(
                                                account.month_expense,
                                            )
                                        }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-1">
                                    <button
                                        @click="openIncomeModal(account)"
                                        class="rounded-lg bg-white/20 p-1.5 transition-colors hover:bg-fin-gain"
                                        title="Add Income"
                                    >
                                        <ArrowDownRight class="h-3 w-3" />
                                    </button>
                                    <button
                                        @click="openExpenseModal(account)"
                                        class="rounded-lg bg-white/20 p-1.5 transition-colors hover:bg-fin-loss"
                                        title="Add Expense"
                                    >
                                        <ArrowUpRight class="h-3 w-3" />
                                    </button>
                                </div>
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
                        <CreditCard
                            class="h-10 w-10 text-muted-foreground/30"
                        />
                    </div>
                    <h3 class="mb-1 text-lg font-bold text-foreground">
                        No wallets yet
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">
                        Add your first wallet to start tracking where your money
                        lives.
                    </p>
                    <button
                        @click="showAddModal = true"
                        class="flex items-center gap-2 rounded-2xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                    >
                        <Plus class="h-4 w-4" /> Add Wallet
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

    <WalletEntryModal
        v-model:open="showAddModal"
        title="Create Wallet"
        @submit="addAccount"
    />

    <WalletEntryModal
        v-model:open="showEditModal"
        title="Save Changes"
        :initialData="(editingAccount as any) || {}"
        @submit="updateAccount"
    />

    <!-- Delete Wallet Confirmation Modal -->
    <Dialog v-model:open="showDeleteModal">
        <DialogContent
            class="max-w-[90vw] rounded-[32px] border border-border/50 bg-card p-6 shadow-2xl sm:max-w-[400px]"
        >
            <DialogHeader class="mb-5">
                <div class="mb-2 flex items-center gap-3">
                    <div
                        class="rounded-xl bg-destructive/10 p-2 text-destructive"
                    >
                        <Trash2 class="h-5 w-5" />
                    </div>
                    <DialogTitle
                        class="font-display text-xl font-semibold tracking-tight text-foreground"
                        >Delete Wallet?</DialogTitle
                    >
                </div>
                <DialogDescription
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    Are you sure you want to delete
                    <span class="font-bold text-foreground">{{
                        accountToDelete?.name
                    }}</span
                    >? This will unlink all transactions associated with this
                    wallet. This action cannot be undone.
                </DialogDescription>
            </DialogHeader>

            <div class="mt-6 flex gap-3">
                <button
                    @click="showDeleteModal = false"
                    class="flex-1 rounded-2xl border border-border px-4 py-3 text-sm font-bold text-muted-foreground transition-colors hover:bg-accent/50 active:scale-[0.98]"
                >
                    Cancel
                </button>
                <button
                    @click="confirmDelete"
                    class="flex-1 rounded-2xl bg-destructive px-4 py-3 text-sm font-bold text-destructive-foreground shadow-lg shadow-destructive/20 transition-colors hover:bg-destructive/90 active:scale-[0.98]"
                >
                    Delete Wallet
                </button>
            </div>
        </DialogContent>
    </Dialog>

    <TransactionModal
        v-model:open="showIncomeModal"
        type="income"
        title="Add Income"
        :initialAccountId="selectedAccountForTransaction?.id"
        @submit="addIncome"
    />

    <TransactionModal
        v-model:open="showExpenseModal"
        type="expense"
        title="Add Expense"
        :initialAccountId="selectedAccountForTransaction?.id"
        @submit="addExpense"
    />
</template>
