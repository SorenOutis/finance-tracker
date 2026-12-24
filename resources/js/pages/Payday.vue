<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    Banknote,
    CalendarClock,
    CheckCircle2,
    Info,
    Pencil,
    PiggyBank,
    Plus,
    ReceiptText,
    ShieldCheck,
    Sparkles,
    Target,
    Trash2,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency, formatMoney } from '@/utils/currency';
import { formatDateOnly } from '@/utils/date';

interface Obligation {
    name: string;
    amount: number;
    date: string;
    days_until: number;
}

interface SavingsGoal {
    id: number;
    name: string;
    required_monthly: number;
    reserve_before_payday: number;
    deadline?: string | null;
}

interface NextPayday {
    date: string;
    days_until: number;
    name: string;
    amount: number;
    frequency: string;
}

interface PaydayData {
    as_of: string;
    currency: string;
    symbol: string;
    has_schedule: boolean;
    source: string;
    next_payday: string | null;
    days_until: number | null;
    expected_income: number;
    available_balance: number;
    obligations_before_payday: Obligation[];
    obligations_total: number;
    required_savings_before_payday: number;
    required_savings_monthly: number;
    savings_goals: SavingsGoal[];
    buffer: number;
    safe_to_spend_total: number | null;
    safe_to_spend_per_day: number | null;
    projected_balance_after_payday: number | null;
    spendable_after_obligations: number;
    risk: string;
    has_sufficient_data: boolean;
    next_paydays: NextPayday[];
    warnings: string[];
    assumptions: string[];
}

interface ScheduleItem {
    id: number;
    name: string;
    amount: number;
    currency: string;
    frequency: string;
    next_pay_date: string | null;
    next_occurrence: string | null;
    day_of_month: number | null;
    second_day_of_month: number | null;
    account_id: number | null;
    is_active: boolean;
    notes: string | null;
}

interface AccountOption {
    id: number;
    name: string;
    currency: string;
}

interface Recommendation {
    id: string;
    severity: string;
    title: string;
    reasoning: string;
    action_label: string;
    action_url: string;
}

interface Props {
    payday: PaydayData;
    schedules: ScheduleItem[];
    accounts: AccountOption[];
    minimumCashBuffer: number;
    baseCurrency: string;
    recommendations: Recommendation[];
    dataQuality: {
        missing_rates: string[];
        has_missing_rates: boolean;
        notes: string[];
    };
    currency: { code: string; symbol: string; decimals: number };
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Payday', href: '/payday' }];
const { addToast } = useToast();
const { confirm } = useConfirm();

const getToday = () =>
    `${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date().getDate()).padStart(2, '0')}`;

const editingId = ref<number | null>(null);
const showForm = ref(false);

const scheduleForm = useForm({
    name: '',
    amount: '',
    frequency: 'monthly',
    next_pay_date: getToday(),
    day_of_month: '' as string | number,
    second_day_of_month: '' as string | number,
    account_id: '' as string | number,
    is_active: true,
    notes: '',
});

const bufferForm = useForm({
    base_currency: props.baseCurrency,
    minimum_cash_buffer: props.minimumCashBuffer,
});

const frequencyOptions = [
    { value: 'monthly', label: 'Monthly' },
    { value: 'semi_monthly', label: 'Semi-monthly' },
    { value: 'biweekly', label: 'Biweekly' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'irregular', label: 'Irregular' },
];

const frequencyLabel = (value: string) =>
    frequencyOptions.find((item) => item.value === value)?.label ?? value;

const requiresDate = computed(() =>
    ['weekly', 'biweekly', 'irregular'].includes(scheduleForm.frequency),
);
const usesDayOfMonth = computed(() =>
    ['monthly', 'semi_monthly'].includes(scheduleForm.frequency),
);

const resetScheduleForm = () => {
    editingId.value = null;
    scheduleForm.reset();
    scheduleForm.frequency = 'monthly';
    scheduleForm.next_pay_date = getToday();
    scheduleForm.is_active = true;
    scheduleForm.clearErrors();
};

const openCreate = () => {
    resetScheduleForm();
    showForm.value = true;
};

const openEdit = (schedule: ScheduleItem) => {
    editingId.value = schedule.id;
    scheduleForm.name = schedule.name;
    scheduleForm.amount = String(schedule.amount);
    scheduleForm.frequency = schedule.frequency;
    scheduleForm.next_pay_date = schedule.next_pay_date ?? getToday();
    scheduleForm.day_of_month = schedule.day_of_month ?? '';
    scheduleForm.second_day_of_month = schedule.second_day_of_month ?? '';
    scheduleForm.account_id = schedule.account_id ?? '';
    scheduleForm.is_active = schedule.is_active;
    scheduleForm.notes = schedule.notes ?? '';
    showForm.value = true;
};

const submitSchedule = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'success' as const,
                title: editingId.value
                    ? 'Payday schedule updated'
                    : 'Payday schedule added',
                message: 'Your safe-to-spend allowance has been recalculated.',
            });
            resetScheduleForm();
            showForm.value = false;
        },
    };

    if (editingId.value) {
        scheduleForm.patch(`/payday-schedules/${editingId.value}`, options);
    } else {
        scheduleForm.post('/payday-schedules', options);
    }
};

const deleteSchedule = async (schedule: ScheduleItem) => {
    const confirmed = await confirm({
        title: `Delete the payday schedule "${schedule.name}"?`,
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete(`/payday-schedules/${schedule.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Payday schedule removed',
                message: schedule.name,
            });
        },
    });
};

const saveBuffer = () => {
    bufferForm.patch('/settings/currency', {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'success',
                title: 'Cash buffer saved',
                message: 'Your payday calculations use the new buffer.',
            });
        },
    });
};

const riskLabel = computed(() => {
    if (props.payday.risk === 'high') return 'Shortfall risk';
    if (props.payday.risk === 'medium') return 'Tight';
    if (props.payday.risk === 'low') return 'On track';
    return 'Set up schedule';
});

const riskClass = computed(() => {
    if (props.payday.risk === 'high') return 'bg-fin-loss/12 text-fin-loss';
    if (props.payday.risk === 'medium') return 'bg-primary/12 text-primary';
    if (props.payday.risk === 'low') return 'bg-fin-gain/12 text-fin-gain';
    return 'bg-muted/60 text-muted-foreground';
});

const formatDay = (date?: string | null) => {
    if (!date) return '—';
    return formatDateOnly(date) || '—';
};
</script>

<template>
    <Head title="Payday Intelligence" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <PageHeader
                eyebrow="Payday Intelligence"
                title="Spend safely until"
                accent="Payday"
                :icon="Banknote"
            >
                Know how much you can safely spend before your next payday.
                Calculations use your recorded balance, upcoming bills, and
                savings goals.
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-bold"
                            :class="riskClass"
                        >
                            <component
                                :is="
                                    payday.risk === 'high'
                                        ? AlertTriangle
                                        : payday.risk === 'low'
                                          ? CheckCircle2
                                          : Info
                                "
                                class="h-3 w-3"
                            />
                            {{ riskLabel }}
                        </span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            @click="openCreate"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            Add schedule
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Data quality warning -->
            <div
                v-if="dataQuality?.notes?.length"
                class="flex items-start gap-2 rounded-2xl border border-fin-loss/25 bg-fin-loss/[0.04] p-3 text-[11px] leading-relaxed text-foreground"
                role="status"
            >
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-fin-loss" />
                <div class="space-y-1">
                    <p v-for="note in dataQuality.notes" :key="note">
                        {{ note }}
                    </p>
                    <Link
                        href="/settings/currency"
                        class="inline-block font-bold text-primary hover:underline"
                        >Set exchange rates →</Link
                    >
                </div>
            </div>

            <!-- Hero: safe to spend -->
            <section
                class="animate-fade-up stagger-1 grid gap-3 sm:gap-4 lg:grid-cols-[1.2fr_1fr]"
            >
                <div
                    class="surface-card relative overflow-hidden rounded-2xl p-4 sm:rounded-[20px] sm:p-6"
                >
                    <div class="relative z-10 flex flex-col gap-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p
                                    class="font-sans text-[9px] font-bold text-muted-foreground/80 sm:text-[10px]"
                                >
                                    Safe to spend before next payday
                                </p>
                                <p
                                    class="font-display mt-2 text-3xl leading-none font-semibold text-primary sm:text-5xl"
                                >
                                    {{
                                        payday.safe_to_spend_per_day !== null
                                            ? formatCurrency(
                                                  payday.safe_to_spend_per_day,
                                              )
                                            : '—'
                                    }}
                                    <span
                                        class="font-sans text-xs font-semibold text-muted-foreground sm:text-sm"
                                        >/ day</span
                                    >
                                </p>
                                <p
                                    class="mt-2 text-[11px] text-muted-foreground"
                                >
                                    <template v-if="payday.has_schedule">
                                        {{
                                            formatCurrency(
                                                payday.safe_to_spend_total ?? 0,
                                            )
                                        }}
                                        total for the
                                        {{
                                            Math.max(1, payday.days_until ?? 0)
                                        }}
                                        day{{
                                            Math.max(
                                                1,
                                                payday.days_until ?? 0,
                                            ) === 1
                                                ? ''
                                                : 's'
                                        }}
                                        before payday.
                                    </template>
                                    <template v-else>
                                        Add a payday schedule to calculate a
                                        safe allowance.
                                    </template>
                                </p>
                            </div>
                            <span
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                            >
                                <ShieldCheck class="h-5 w-5" />
                            </span>
                        </div>

                        <div
                            class="grid grid-cols-2 gap-2 border-t border-border/40 pt-3 sm:grid-cols-3"
                        >
                            <div>
                                <p
                                    class="text-[9px] font-semibold text-muted-foreground"
                                >
                                    Next payday
                                </p>
                                <p
                                    class="mt-0.5 text-xs font-bold text-foreground sm:text-sm"
                                >
                                    {{
                                        payday.next_payday
                                            ? formatDay(payday.next_payday)
                                            : 'Not set'
                                    }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    <template v-if="payday.has_schedule">
                                        {{
                                            payday.days_until === 0
                                                ? 'Today'
                                                : `In ${payday.days_until} day${payday.days_until === 1 ? '' : 's'}`
                                        }}
                                    </template>
                                    <template v-else>No schedule yet</template>
                                </p>
                            </div>
                            <div>
                                <p
                                    class="text-[9px] font-semibold text-muted-foreground"
                                >
                                    Expected income
                                </p>
                                <p
                                    class="mt-0.5 font-mono text-xs font-bold text-fin-gain sm:text-sm"
                                >
                                    {{ formatCurrency(payday.expected_income) }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    On payday
                                </p>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <p
                                    class="text-[9px] font-semibold text-muted-foreground"
                                >
                                    Projected after payday
                                </p>
                                <p
                                    class="mt-0.5 font-mono text-xs font-bold sm:text-sm"
                                    :class="
                                        (payday.projected_balance_after_payday ??
                                            0) >= 0
                                            ? 'text-foreground'
                                            : 'text-fin-loss'
                                    "
                                >
                                    {{
                                        payday.projected_balance_after_payday !==
                                        null
                                            ? formatCurrency(
                                                  payday.projected_balance_after_payday,
                                              )
                                            : '—'
                                    }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    Estimate
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="payday.warnings.length"
                            class="space-y-1 rounded-xl border border-border/40 bg-muted/20 p-2.5"
                        >
                            <p
                                v-for="warning in payday.warnings"
                                :key="warning"
                                class="flex items-start gap-1.5 text-[10px] leading-snug text-foreground"
                            >
                                <AlertTriangle
                                    class="mt-0.5 h-3 w-3 shrink-0 text-primary"
                                />
                                {{ warning }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Breakdown -->
                <div class="grid grid-cols-2 gap-3 sm:gap-4">
                    <div class="surface-card premium-hover p-3.5 sm:p-4">
                        <p
                            class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                        >
                            <Wallet class="h-3 w-3" /> Available balance
                        </p>
                        <p
                            class="mt-1 font-mono text-sm font-bold text-foreground sm:text-base"
                        >
                            {{ formatCurrency(payday.available_balance) }}
                        </p>
                        <p class="mt-0.5 text-[9px] text-muted-foreground">
                            Converted to {{ payday.currency }}
                        </p>
                    </div>
                    <div class="surface-card premium-hover p-3.5 sm:p-4">
                        <p
                            class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                        >
                            <ReceiptText class="h-3 w-3" /> Bills before payday
                        </p>
                        <p
                            class="mt-1 font-mono text-sm font-bold text-fin-loss sm:text-base"
                        >
                            {{ formatCurrency(payday.obligations_total) }}
                        </p>
                        <p class="mt-0.5 text-[9px] text-muted-foreground">
                            {{ payday.obligations_before_payday.length }} due
                            item{{
                                payday.obligations_before_payday.length === 1
                                    ? ''
                                    : 's'
                            }}
                        </p>
                    </div>
                    <div class="surface-card premium-hover p-3.5 sm:p-4">
                        <p
                            class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                        >
                            <Target class="h-3 w-3" /> Savings reserve
                        </p>
                        <p
                            class="mt-1 font-mono text-sm font-bold text-foreground sm:text-base"
                        >
                            {{
                                formatCurrency(
                                    payday.required_savings_before_payday,
                                )
                            }}
                        </p>
                        <p class="mt-0.5 text-[9px] text-muted-foreground">
                            {{
                                formatCurrency(payday.required_savings_monthly)
                            }}
                            / month goals
                        </p>
                    </div>
                    <div class="surface-card premium-hover p-3.5 sm:p-4">
                        <p
                            class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                        >
                            <PiggyBank class="h-3 w-3" /> Cash buffer
                        </p>
                        <p
                            class="mt-1 font-mono text-sm font-bold text-foreground sm:text-base"
                        >
                            {{ formatCurrency(payday.buffer) }}
                        </p>
                        <p class="mt-0.5 text-[9px] text-muted-foreground">
                            Preferred minimum kept
                        </p>
                    </div>
                </div>
            </section>

            <!-- Obligations + goals + assumptions -->
            <section class="grid gap-3 sm:gap-4 lg:grid-cols-3">
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <CalendarClock class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Upcoming obligations
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Bills due on or before payday
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="payday.obligations_before_payday.length"
                        class="divide-y divide-border/30"
                    >
                        <div
                            v-for="(
                                item, index
                            ) in payday.obligations_before_payday"
                            :key="`${item.name}-${item.date}-${index}`"
                            class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-semibold text-foreground"
                                >
                                    {{ item.name }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ formatDay(item.date) }} ·
                                    {{
                                        item.days_until === 0
                                            ? 'today'
                                            : `in ${item.days_until}d`
                                    }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 font-mono text-[11px] font-bold text-foreground"
                            >
                                {{ formatCurrency(item.amount) }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        {{
                            payday.has_schedule
                                ? 'No recurring bills due before your next payday.'
                                : 'Set a payday schedule to see bills due before payday.'
                        }}
                    </p>
                </div>

                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Target class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Savings contributions
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Required for goals with deadlines
                            </p>
                        </div>
                    </div>
                    <div v-if="payday.savings_goals.length" class="space-y-2">
                        <div
                            v-for="goal in payday.savings_goals"
                            :key="goal.id"
                            class="flex items-center justify-between gap-2 rounded-xl border border-border/40 bg-muted/20 p-2.5"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-semibold text-foreground"
                                >
                                    {{ goal.name }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ formatCurrency(goal.required_monthly) }}
                                    / month
                                    <template v-if="goal.deadline">
                                        · by {{ formatDay(goal.deadline) }}
                                    </template>
                                </p>
                            </div>
                            <span
                                class="shrink-0 font-mono text-[11px] font-bold text-foreground"
                            >
                                {{ formatCurrency(goal.reserve_before_payday) }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-[11px] text-muted-foreground">
                        No savings goals with deadlines yet. Add a goal on the
                        dashboard to reserve contributions automatically.
                    </p>
                </div>

                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Info class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                How this is calculated
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Transparent assumptions
                            </p>
                        </div>
                    </div>
                    <ul class="space-y-2">
                        <li
                            v-for="assumption in payday.assumptions"
                            :key="assumption"
                            class="flex items-start gap-2 text-[11px] leading-relaxed text-muted-foreground"
                        >
                            <span
                                class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"
                            ></span>
                            {{ assumption }}
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Next paydays + recommendations -->
            <section
                v-if="payday.next_paydays.length || recommendations.length"
                class="grid gap-3 sm:gap-4 lg:grid-cols-2"
            >
                <div
                    v-if="payday.next_paydays.length"
                    class="surface-card p-4 sm:rounded-[20px] sm:p-5"
                >
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Banknote class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Upcoming paydays
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Based on your configured schedule
                            </p>
                        </div>
                    </div>
                    <div class="divide-y divide-border/30">
                        <div
                            v-for="(item, index) in payday.next_paydays"
                            :key="`${item.date}-${index}`"
                            class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-semibold text-foreground"
                                >
                                    {{ item.name }}
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    {{ formatDay(item.date) }} ·
                                    {{ frequencyLabel(item.frequency) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 font-mono text-[11px] font-bold text-fin-gain"
                            >
                                +{{ formatCurrency(item.amount) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div
                    v-if="recommendations.length"
                    class="surface-card p-4 sm:rounded-[20px] sm:p-5"
                >
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Sparkles class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Recommended actions
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Explained with your real figures
                            </p>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Link
                            v-for="rec in recommendations"
                            :key="rec.id"
                            :href="rec.action_url"
                            class="group flex items-start gap-2.5 rounded-xl border border-border/40 bg-muted/20 p-2.5 transition-colors hover:border-primary/30 hover:bg-card"
                        >
                            <AlertTriangle
                                class="mt-0.5 h-3.5 w-3.5 shrink-0"
                                :class="
                                    rec.severity === 'danger'
                                        ? 'text-fin-loss'
                                        : 'text-primary'
                                "
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block text-[11px] font-bold text-foreground"
                                >
                                    {{ rec.title }}
                                </span>
                                <span
                                    class="line-clamp-2 block text-[10px] leading-snug text-muted-foreground"
                                >
                                    {{ rec.reasoning }}
                                </span>
                            </span>
                            <ArrowRight
                                class="mt-1 h-3 w-3 shrink-0 text-muted-foreground/50 transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
                            />
                        </Link>
                    </div>
                </div>
            </section>

            <!-- Schedule form -->
            <section
                v-if="showForm"
                class="surface-card animate-fade-up rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
            >
                <div class="mb-3 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <Plus class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                {{
                                    editingId
                                        ? 'Edit payday schedule'
                                        : 'Add payday schedule'
                                }}
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Expected income dates are used to calculate
                                safe-to-spend
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
                        aria-label="Close form"
                        @click="
                            showForm = false;
                            resetScheduleForm();
                        "
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form
                    class="grid gap-3 sm:grid-cols-2"
                    @submit.prevent="submitSchedule"
                >
                    <div>
                        <label
                            for="payday-name"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Name
                        </label>
                        <input
                            id="payday-name"
                            v-model="scheduleForm.name"
                            type="text"
                            placeholder="e.g. Salary"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="scheduleForm.errors.name"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.name }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="payday-amount"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Expected net amount per payday
                        </label>
                        <input
                            id="payday-amount"
                            v-model="scheduleForm.amount"
                            type="number"
                            step="0.01"
                            min="0"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="scheduleForm.errors.amount"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="payday-frequency"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Frequency
                        </label>
                        <select
                            id="payday-frequency"
                            v-model="scheduleForm.frequency"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        >
                            <option
                                v-for="option in frequencyOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                        <p
                            v-if="scheduleForm.errors.frequency"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.frequency }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="payday-account"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Wallet (optional)
                        </label>
                        <select
                            id="payday-account"
                            v-model="scheduleForm.account_id"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        >
                            <option value="">
                                Use base currency ({{ baseCurrency }})
                            </option>
                            <option
                                v-for="account in accounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name }} ({{ account.currency }})
                            </option>
                        </select>
                        <p
                            v-if="scheduleForm.errors.account_id"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.account_id }}
                        </p>
                    </div>

                    <div v-if="usesDayOfMonth">
                        <label
                            for="payday-day"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Day of month
                        </label>
                        <input
                            id="payday-day"
                            v-model.number="scheduleForm.day_of_month"
                            type="number"
                            min="1"
                            max="31"
                            placeholder="e.g. 15"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="scheduleForm.errors.day_of_month"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.day_of_month }}
                        </p>
                    </div>
                    <div v-if="scheduleForm.frequency === 'semi_monthly'">
                        <label
                            for="payday-day2"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Second day of month
                        </label>
                        <input
                            id="payday-day2"
                            v-model.number="scheduleForm.second_day_of_month"
                            type="number"
                            min="1"
                            max="31"
                            placeholder="e.g. 30"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="scheduleForm.errors.second_day_of_month"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.second_day_of_month }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="payday-next"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            {{
                                requiresDate
                                    ? 'Next pay date'
                                    : 'Next pay date (optional anchor)'
                            }}
                        </label>
                        <input
                            id="payday-next"
                            v-model="scheduleForm.next_pay_date"
                            type="date"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="scheduleForm.errors.next_pay_date"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ scheduleForm.errors.next_pay_date }}
                        </p>
                        <p
                            v-if="!requiresDate"
                            class="mt-0.5 text-[9px] text-muted-foreground"
                        >
                            Next occurrence is calculated from your day of
                            month.
                        </p>
                    </div>
                    <div class="sm:col-span-2">
                        <label
                            for="payday-notes"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Notes (optional)
                        </label>
                        <input
                            id="payday-notes"
                            v-model="scheduleForm.notes"
                            type="text"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                    </div>
                    <div
                        class="flex flex-wrap items-center gap-2 sm:col-span-2"
                    >
                        <button
                            type="submit"
                            :disabled="scheduleForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-50"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            {{ editingId ? 'Save changes' : 'Add schedule' }}
                        </button>
                        <button
                            type="button"
                            class="rounded-xl border border-border/60 px-3.5 py-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted/40"
                            @click="
                                showForm = false;
                                resetScheduleForm();
                            "
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </section>

            <!-- Schedule list + buffer -->
            <section class="grid gap-3 sm:gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="rounded-lg bg-primary/10 p-1.5 text-primary"
                            >
                                <CalendarClock class="h-4 w-4" />
                            </span>
                            <div>
                                <h2
                                    class="font-display text-sm font-bold text-foreground"
                                >
                                    Your payday schedules
                                </h2>
                                <p class="text-[10px] text-muted-foreground">
                                    Expected income dates and amounts
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-[10px] font-bold text-primary transition-colors hover:bg-primary/20"
                            @click="openCreate"
                        >
                            <Plus class="h-3 w-3" /> Add
                        </button>
                    </div>

                    <div v-if="schedules.length" class="space-y-2">
                        <div
                            v-for="schedule in schedules"
                            :key="schedule.id"
                            class="flex items-start justify-between gap-3 rounded-xl border border-border/40 bg-muted/20 p-3"
                            :class="!schedule.is_active ? 'opacity-60' : ''"
                        >
                            <div class="min-w-0">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <p
                                        class="truncate text-[11px] font-bold text-foreground sm:text-xs"
                                    >
                                        {{ schedule.name }}
                                    </p>
                                    <span
                                        class="rounded-full bg-card px-1.5 py-0.5 text-[8px] font-bold text-muted-foreground ring-1 ring-border/50"
                                    >
                                        {{ frequencyLabel(schedule.frequency) }}
                                    </span>
                                    <span
                                        v-if="!schedule.is_active"
                                        class="rounded-full bg-muted px-1.5 py-0.5 text-[8px] font-bold text-muted-foreground"
                                        >Paused</span
                                    >
                                </div>
                                <p
                                    class="mt-0.5 text-[10px] text-muted-foreground"
                                >
                                    {{
                                        formatMoney(
                                            schedule.amount,
                                            schedule.currency,
                                        )
                                    }}
                                    per payday · next
                                    {{
                                        formatDay(
                                            schedule.next_occurrence ??
                                                schedule.next_pay_date,
                                        )
                                    }}
                                    <template v-if="schedule.notes">
                                        · {{ schedule.notes }}</template
                                    >
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <button
                                    type="button"
                                    class="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-card hover:text-primary"
                                    :aria-label="`Edit ${schedule.name}`"
                                    @click="openEdit(schedule)"
                                >
                                    <Pencil class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Delete ${schedule.name}`"
                                    @click="deleteSchedule(schedule)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                    <div
                        v-else
                        class="flex flex-col items-start gap-1 rounded-xl border border-dashed border-border/60 p-4"
                    >
                        <p class="text-[11px] font-bold text-foreground">
                            No payday schedule yet
                        </p>
                        <p class="text-[10px] text-muted-foreground">
                            Add your salary or recurring income schedule so the
                            app can calculate safe-to-spend and payday-aware
                            forecasts.
                        </p>
                        <button
                            type="button"
                            class="mt-2 inline-flex items-center gap-1.5 rounded-xl bg-primary px-3 py-1.5 text-[10px] font-bold text-primary-foreground hover:bg-primary/90"
                            @click="openCreate"
                        >
                            <Plus class="h-3 w-3" /> Add your first schedule
                        </button>
                    </div>
                </div>

                <div class="surface-card p-4 sm:rounded-[20px] sm:p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-primary/10 p-1.5 text-primary"
                        >
                            <PiggyBank class="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Preferred cash buffer
                            </h2>
                            <p class="text-[10px] text-muted-foreground">
                                Minimum balance to protect before spending
                            </p>
                        </div>
                    </div>
                    <form @submit.prevent="saveBuffer">
                        <label
                            for="cash-buffer"
                            class="block text-[10px] font-bold text-foreground"
                        >
                            Buffer amount ({{ baseCurrency }})
                        </label>
                        <input
                            id="cash-buffer"
                            v-model="bufferForm.minimum_cash_buffer"
                            type="number"
                            min="0"
                            step="0.01"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="bufferForm.errors.minimum_cash_buffer"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ bufferForm.errors.minimum_cash_buffer }}
                        </p>
                        <p
                            class="mt-1.5 text-[10px] leading-relaxed text-muted-foreground"
                        >
                            Safe-to-spend reserves this amount so your balance
                            does not fall below your preferred minimum.
                        </p>
                        <button
                            type="submit"
                            :disabled="bufferForm.processing"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-50"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" /> Save buffer
                        </button>
                    </form>
                    <div class="mt-4 border-t border-border/40 pt-3">
                        <Link
                            href="/forecast"
                            class="inline-flex items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                        >
                            See payday-aware cash flow forecast
                            <ArrowRight class="h-3 w-3" />
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
