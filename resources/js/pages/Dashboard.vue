<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { router } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import { Chart as ChartJS, registerables } from 'chart.js';
import gsap from 'gsap';
import {
    Wallet,
    TrendingDown,
    DollarSign,
    PieChart,
    Plus,
    ArrowUpRight,
    ArrowDownRight,
    Target,
    CalendarClock,
    Flame,
    Activity,
    Zap,
    AlertCircle,
    X,
    CreditCard,
    Smartphone,
    Landmark,
    Coins,
    Bitcoin,
    MoreHorizontal,
    ChevronDown,
    Sparkles,
    ArrowRight,
    Lightbulb,
    TrendingUp,
    Banknote,
    ShieldCheck,
    PiggyBank,
    AlertTriangle,
    Info,
    Eye,
    EyeOff,
} from 'lucide-vue-next';
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Line as LineChart } from 'vue-chartjs';
import MonthPickerSheet from '@/components/MonthPickerSheet.vue';
import PullToRefresh from '@/components/PullToRefresh.vue';
import RecurringEntryModal from '@/components/RecurringEntryModal.vue';
import DashboardSkeleton from '@/components/Skeletons/DashboardSkeleton.vue';
import TransactionModal from '@/components/TransactionModal.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { useChartDefaults } from '@/composables/useChartDefaults';
import { useConfirm } from '@/composables/useConfirm';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useNumberAnimation } from '@/composables/useNumberAnimation';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as dashboardRoute } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';
import { formatDateOnly } from '@/utils/date';

ChartJS.register(...registerables);

interface Entry {
    id: number;
    amount: number;
    date: string;
    category?: string;
    description?: string;
}
interface User {
    id: number;
    name: string;
    email: string;
    is_onboarded: boolean;
}
interface DashboardData {
    totalIncome: number;
    totalExpense: number;
    netIncome: number;
    netWorth: number;
    totalBalance: number;
    prevMonthIncome: number;
    prevMonthExpense: number;
}
interface DailySpendingItem {
    day: number;
    amount: number;
}
interface CategoryBreakdownItem {
    category: string;
    amount: number;
    percentage: number;
}
interface TransactionStats {
    total: number;
    incomeCount: number;
    expenseCount: number;
    avgExpense: number;
    daysNoSpending: number;
}
interface ActivityItem {
    id: number;
    type: string;
    amount: number;
    category?: string;
    description?: string;
    date: string;
    timestamp: number;
}
interface YtdData {
    income: number;
    expense: number;
    net: number;
    dayOfYear: number;
    daysInYear: number;
}
interface GoalItem {
    id: number;
    name: string;
    target_amount: number;
    current_amount: number;
    deadline?: string;
    color: string;
}

interface BillItem {
    id: number;
    name: string;
    amount: number;
    next_due_date: string;
    days_until: number;
    frequency: string;
    color: string | null;
}
interface RecurringIncome {
    id: number;
    name: string;
    amount: number;
    frequency: string;
    next_due_date: string;
    color: string | null;
}
interface AccountItem {
    id: number;
    name: string;
    type: string;
    color: string | null;
    currency?: string;
    balance: number;
    balance_base?: number | null;
    converted?: boolean;
    last4: string | null;
    holder_name: string | null;
    month_income: number;
    month_expense: number;
}

interface InsightItem {
    id: string;
    type: string;
    severity: 'danger' | 'warning' | 'info' | 'success';
    title: string;
    message: string;
    metric?: string | null;
    action_label?: string | null;
    action_url?: string | null;
}
interface PaydaySummary {
    has_schedule: boolean;
    next_payday: string | null;
    days_until: number | null;
    expected_income: number;
    available_balance: number;
    obligations_total: number;
    required_savings_before_payday: number;
    buffer: number;
    safe_to_spend_total: number | null;
    safe_to_spend_per_day: number | null;
    projected_balance_after_payday: number | null;
    risk: string;
    warnings: string[];
}
interface IntelligenceData {
    insights: InsightItem[];
    forecast: {
        days: number;
        projected_balance: number;
        expected_income: number;
        expected_expenses: number;
        fixed_expenses?: number;
        variable_expenses?: number;
        lowest_balance: number;
        lowest_balance_date: string;
        negative_balance_dates: string[];
        risk: 'low' | 'medium' | 'high';
        has_sufficient_data: boolean;
        confidence?: string;
        confidence_label?: string;
        uses_payday_schedules?: boolean;
    };
    payday?: PaydaySummary;
    recommendations?: {
        id: string;
        severity: string;
        title: string;
        reasoning: string;
        action_label: string;
        action_url: string;
    }[];
    dataQuality?: {
        missing_rates: string[];
        has_missing_rates: boolean;
        notes: string[];
    };
    aiEnabled: boolean;
}

interface Props {
    user: User;
    dashboard: DashboardData;
    incomeEntries: Entry[];
    expenseEntries: Entry[];
    dailySpending: DailySpendingItem[];
    expensesByCategory: CategoryBreakdownItem[];
    topExpense: {
        amount: number;
        category: string;
        description?: string;
        date: string;
    } | null;
    transactionStats: TransactionStats;
    recentActivity: ActivityItem[];
    savingsStreak: number;
    ytd: YtdData;
    budget: { monthly_limit: number } | null;
    financialGoals: GoalItem[];
    recurringIncomes: RecurringIncome[];
    upcomingBills: BillItem[];
    accounts: AccountItem[];
    intelligence: IntelligenceData;
}

const props = defineProps<Props>();
const page = usePage();
const justOnboarded = computed(
    () => page.props.flash?.onboarding_completed === true,
);
const tourSeen = useStorage('seen-tour-dashboard', false);
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboardRoute() },
];

const { isLoading } = usePageLoading(600);
const { chartColors, isDark } = useChartDefaults();

// Date handling
const getYYYYMMDD = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const getInitialDate = () =>
    new URLSearchParams(window.location.search).get('date') ||
    getYYYYMMDD(new Date());
const selectedDate = ref(getInitialDate());
const currentMonth = computed(() => new Date(selectedDate.value));
const fmtMonthYear = (d: Date) =>
    d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
const fmtYearMonth = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;

watch(selectedDate, () => {
    router.get(
        dashboardRoute(),
        { date: selectedDate.value },
        { preserveState: true, preserveScroll: true },
    );
});

// MoM changes
const incomeChange = computed(() =>
    props.dashboard.prevMonthIncome === 0
        ? null
        : ((props.dashboard.totalIncome - props.dashboard.prevMonthIncome) /
              props.dashboard.prevMonthIncome) *
          100,
);
const expenseChange = computed(() =>
    props.dashboard.prevMonthExpense === 0
        ? null
        : ((props.dashboard.totalExpense - props.dashboard.prevMonthExpense) /
              props.dashboard.prevMonthExpense) *
          100,
);

// Financial health score (0-100)
const healthScore = computed(() => {
    let score = 50;
    const savingsRate =
        props.dashboard.totalIncome > 0
            ? (props.dashboard.netIncome / props.dashboard.totalIncome) * 100
            : 0;
    if (savingsRate >= 20) score += 25;
    else if (savingsRate >= 10) score += 15;
    else if (savingsRate > 0) score += 5;
    else score -= 15;
    if (props.savingsStreak >= 3) score += 15;
    else if (props.savingsStreak >= 1) score += 5;
    if (
        props.budget &&
        props.dashboard.totalExpense <= props.budget.monthly_limit
    )
        score += 10;
    return Math.max(0, Math.min(100, score));
});
const healthLabel = computed(() => {
    if (healthScore.value >= 80) return 'Excellent';
    if (healthScore.value >= 60) return 'Good';
    if (healthScore.value >= 40) return 'Fair';
    return 'Needs Work';
});
const healthColor = computed(() => {
    if (healthScore.value >= 80) return '#3c4d3d';
    if (healthScore.value >= 60) return '#6d7767';
    if (healthScore.value >= 40) return '#6d7767';
    return '#b93a36';
});
const healthSummary = computed(() => {
    if (healthScore.value >= 80)
        return "You're doing amazing! Your financial habits are top-notch.";
    if (healthScore.value >= 60)
        return "Good job! You're on the right track with your finances.";
    if (healthScore.value >= 40)
        return "Not bad, but there's room for improvement in your spending.";
    return 'Time to review your budget. Small changes can make a big difference.';
});

const savingsRate = computed(() =>
    props.dashboard.totalIncome === 0
        ? 0
        : ((props.dashboard.totalIncome - props.dashboard.totalExpense) /
              props.dashboard.totalIncome) *
          100,
);

const animatedIncome = useNumberAnimation(() => props.dashboard.totalIncome);
const animatedExpense = useNumberAnimation(() => props.dashboard.totalExpense);
const animatedNetIncome = useNumberAnimation(() => props.dashboard.netIncome);
const animatedTotalBalance = useNumberAnimation(
    () => props.dashboard.totalBalance,
);
const animatedNetWorth = useNumberAnimation(() => props.dashboard.netWorth);

const hideBalances = useStorage('dashboard-hide-balances', false);

const formatBalanceParts = (amount: number) => {
    const formatted = formatCurrency(amount);
    const dotIndex = formatted.lastIndexOf('.');

    if (dotIndex === -1) {
        return { whole: formatted, fraction: '' };
    }

    return {
        whole: formatted.slice(0, dotIndex),
        fraction: formatted.slice(dotIndex),
    };
};

const maskAmount = (formatted: string) =>
    hideBalances.value ? '••••••' : formatted;

const totalBalanceParts = computed(() =>
    formatBalanceParts(animatedTotalBalance.value),
);

const cashflowShare = computed(() => {
    const income = Math.max(0, props.dashboard.totalIncome);
    const expense = Math.max(0, props.dashboard.totalExpense);
    const total = income + expense;

    if (total === 0) {
        return { incomePct: 50, expensePct: 50, empty: true };
    }

    const incomePct = Math.round((income / total) * 100);
    return {
        incomePct,
        expensePct: 100 - incomePct,
        empty: false,
    };
});

const budgetPercent = computed(() => {
    if (!props.budget || props.budget.monthly_limit <= 0) {
        return null;
    }

    return Math.min(
        100,
        Math.round(
            (props.dashboard.totalExpense / props.budget.monthly_limit) * 100,
        ),
    );
});

const displayStats = computed(() => [
    {
        label: 'Monthly Income',
        value: formatCurrency(animatedIncome.value),
        icon: Wallet,
        tint: 'stat-tint-income',
        change: incomeChange.value,
        changeInverted: false,
    },
    {
        label: 'Monthly Expenses',
        value: formatCurrency(animatedExpense.value),
        icon: TrendingDown,
        tint: 'stat-tint-expense',
        change: expenseChange.value,
        changeInverted: true,
    },
    {
        label: 'Monthly Net',
        value: formatCurrency(animatedNetIncome.value),
        icon: DollarSign,
        tint:
            props.dashboard.netIncome >= 0
                ? 'stat-tint-positive'
                : 'stat-tint-negative',
        change: null,
        changeInverted: false,
        colorClass:
            props.dashboard.netIncome >= 0 ? 'text-fin-gain' : 'text-fin-loss',
    },
    {
        label: 'Total Balance',
        value: formatCurrency(animatedTotalBalance.value),
        icon: PieChart,
        tint: 'stat-tint-accent',
        change: null,
        changeInverted: false,
    },
]);

// Animated savings ring
const animatedSR = ref(0);
const R = 54;
const C = 2 * Math.PI * R;
const ringOffset = computed(
    () => C - (Math.max(0, Math.min(100, animatedSR.value)) / 100) * C,
);
// Animated health ring
const animatedHS = ref(0);
const healthOffset = computed(
    () => C - (Math.max(0, Math.min(100, animatedHS.value)) / 100) * C,
);

// Sparkline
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
            titleColor: '#ffffff',
            bodyColor: '#ffffff',
            borderColor: isDark.value ? '#262626' : '#dcdcdc',
            borderWidth: 1,
            cornerRadius: 8,
            padding: 10,
            displayColors: false,
            callbacks: {
                title: (i: any[]) => `Day ${i[0].label}`,
                label: (i: any) => formatCurrency(Number(i.raw)),
            },
        },
    },
    scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
    interaction: { mode: 'index' as const, intersect: false },
    animation: { duration: 1000, easing: 'easeInOutQuart' as const },
}));

const catColors = [
    chartColors.teal,
    chartColors.azure,
    chartColors.amber,
    chartColors.slate,
    chartColors.loss,
];

// Modals
const incomeModalIntent = useStorage('dashboard-income-modal', false);
const expenseModalIntent = useStorage('dashboard-expense-modal', false);
const showIncomeModal = ref(false);
const showExpenseModal = ref(false);

// The command palette stores an intent flag; open once, then clear it.
if (incomeModalIntent.value) {
    showIncomeModal.value = true;
    incomeModalIntent.value = false;
}
if (expenseModalIntent.value) {
    showExpenseModal.value = true;
    expenseModalIntent.value = false;
}
const showBudgetModal = ref(false);
const showGoalModal = ref(false);
const budgetModalRef = ref<HTMLElement | null>(null);
const goalModalRef = ref<HTMLElement | null>(null);

useFocusTrap(
    showBudgetModal,
    budgetModalRef,
    () => (showBudgetModal.value = false),
);
useFocusTrap(showGoalModal, goalModalRef, () => (showGoalModal.value = false));
const showOnboarding = ref(false);
const onboardingStep = ref(1);
const totalOnboardingSteps = 5;
const tooltipStyle = ref<Record<string, string>>({
    top: '50%',
    left: '50%',
    transform: 'translate(-50%, -50%)',
    width: 'calc(100vw - 48px)',
    maxWidth: '400px',
    position: 'fixed',
});
const tooltipSide = ref<'top' | 'bottom'>('bottom');

const updateTooltipPosition = () => {
    if (!showOnboarding.value) return;

    if (onboardingStep.value === 1 || onboardingStep.value === 5) {
        tooltipStyle.value = {
            top: '50%',
            left: '50%',
            transform: 'translate(-50%, -50%)',
            width: 'calc(100vw - 48px)',
            maxWidth: '400px',
            position: 'fixed',
        };
        tooltipSide.value = 'bottom';
        return;
    }

    const target = document.querySelector(
        `.onboarding-target-${onboardingStep.value}`,
    );
    if (target) {
        const rect = target.getBoundingClientRect();
        const isSmallScreen = window.innerWidth < 640;

        // Position tooltip below the element if there's space, otherwise above
        const spaceBelow = window.innerHeight - rect.bottom;
        const positionAbove = spaceBelow < 250;
        tooltipSide.value = positionAbove ? 'bottom' : 'top'; // Tooltip is on top of element -> arrow is at bottom (so tooltip is 'top')

        tooltipStyle.value = {
            top: positionAbove ? `${rect.top - 20}px` : `${rect.bottom + 20}px`,
            left: isSmallScreen ? '50%' : `${rect.left + rect.width / 2}px`,
            transform: isSmallScreen
                ? `translate(-50%, ${positionAbove ? '-100%' : '0'})`
                : `translate(-50%, ${positionAbove ? '-100%' : '0'})`,
            maxWidth: isSmallScreen ? 'calc(100vw - 48px)' : '320px',
            position: 'fixed',
        };
    }
};

const completeOnboarding = () => {
    showOnboarding.value = false;
    onboardingStep.value = 1;
    tourSeen.value = true;
};

const nextOnboardingStep = () => {
    if (onboardingStep.value < totalOnboardingSteps) {
        onboardingStep.value++;
    } else {
        completeOnboarding();
    }
};

const prevOnboardingStep = () => {
    if (onboardingStep.value > 1) {
        onboardingStep.value--;
    }
};

// Timeouts are tracked so onboarding can never touch a detached component.
const pendingTimeouts = new Set<ReturnType<typeof setTimeout>>();
const scheduleTimeout = (callback: () => void, delay: number) => {
    const id = setTimeout(() => {
        pendingTimeouts.delete(id);
        callback();
    }, delay);
    pendingTimeouts.add(id);
};
const clearPendingTimeouts = () => {
    pendingTimeouts.forEach((id) => clearTimeout(id));
    pendingTimeouts.clear();
};

watch(onboardingStep, (newStep) => {
    scheduleTimeout(() => {
        const target = document.querySelector(`.onboarding-target-${newStep}`);
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            scheduleTimeout(updateTooltipPosition, 400); // Wait for scroll to finish
        } else {
            updateTooltipPosition();
        }
    }, 100);
});

const handleDashboardResize = () => updateTooltipPosition();
const handleDashboardKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && showOnboarding.value) {
        completeOnboarding();
    }
};
let handleDashboardScroll: (() => void) | null = null;

onMounted(() => {
    // Animate rings using GSAP
    gsap.to(animatedSR, {
        value: Math.max(0, Math.min(100, savingsRate.value)),
        duration: 1.5,
        ease: 'expo.out',
        delay: 0.2,
    });

    gsap.to(animatedHS, {
        value: healthScore.value,
        duration: 1.5,
        ease: 'expo.out',
        delay: 0.4,
    });

    window.addEventListener('resize', handleDashboardResize);

    // Scroll listener for sticky month bar
    handleDashboardScroll = () => {
        const hero = document.querySelector('.dashboard-hero');
        if (hero) {
            const heroBottom = hero.getBoundingClientRect().bottom;
            showStickyMonth.value = heroBottom < -60;
        }
    };
    window.addEventListener('scroll', handleDashboardScroll, { passive: true });
    window.addEventListener('keydown', handleDashboardKeydown);

    // Freshly onboarded users go straight into the guided tour.
    if (justOnboarded.value) {
        showWelcomeModal.value = false;
        onboardingStep.value = 1;
        showOnboarding.value = true;
        scheduleTimeout(updateTooltipPosition, 400);
    } else if (!tourSeen.value && !showWelcomeModal.value) {
        onboardingStep.value = 1;
        showOnboarding.value = true;
        updateTooltipPosition();
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', handleDashboardResize);
    window.removeEventListener('keydown', handleDashboardKeydown);
    if (handleDashboardScroll) {
        window.removeEventListener('scroll', handleDashboardScroll);
    }
    gsap.killTweensOf(animatedSR);
    gsap.killTweensOf(animatedHS);
    clearPendingTimeouts();
});

const startOnboardingFromWelcome = () => {
    showWelcomeModal.value = false;
    onboardingStep.value = 1;
    showOnboarding.value = true;
    scheduleTimeout(updateTooltipPosition, 300);
};

const highlightClass = (targetStep: number) => {
    if (!showOnboarding.value || onboardingStep.value !== targetStep) return '';
    return `onboarding-target-${targetStep} relative z-[100] ring-4 ring-primary ring-offset-4 ring-offset-background rounded-[20px] transition-colors duration-500 bg-background pointer-events-auto`;
};

// Remove getTooltipPosition computed as we now use tooltipStyle
const showWelcomeModal = useStorage('show-welcome-modal-v1', true);
const showRecurringModal = ref(false);
const showMonthPicker = ref(false);

// Collapsible section states (persisted to localStorage)
const sectionStates = useStorage('dash-sections', {
    wallets: false,
    incomes: false,
    bills: false,
    spending: false,
    budget: false,
    categories: false,
    goals: false,
    activity: false,
});

function toggleSection(key: string) {
    const k = key as keyof typeof sectionStates.value;
    sectionStates.value[k] = !sectionStates.value[k];
}

// Sticky month bar visibility
const showStickyMonth = ref(false);

// Forms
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

const { addToast } = useToast();
const { confirm } = useConfirm();

// Wallet card helpers
const walletDefColors: Record<string, string> = {
    gcash: '#3c4d3d',
    maya: '#3c4d3d',
    paypal: '#6d7767',
    bank: '#6d7767',
    cash: '#6d7767',
    credit_card: '#304333',
    crypto: '#6d7767',
    other: '#3c4d3d',
};
const walletGradient = (type: string, color: string | null) =>
    color || walletDefColors[type] || '#3c4d3d';
const simpleGradient = (color: string | null, def: string) => color || def;
const walletIcon = (type: string) =>
    ({
        gcash: Smartphone,
        maya: Smartphone,
        paypal: Wallet,
        bank: Landmark,
        cash: Coins,
        credit_card: CreditCard,
        crypto: Bitcoin,
    })[type] || MoreHorizontal;
const walletLabel = (type: string) =>
    ({
        gcash: 'GCash',
        maya: 'Maya',
        paypal: 'PayPal',
        bank: 'Bank',
        cash: 'Cash',
        credit_card: 'Credit Card',
        crypto: 'Crypto',
    })[type] || type;
const budgetForm = useForm({
    monthly_limit: props.budget?.monthly_limit?.toString() || '',
});
const goalForm = useForm({
    name: '',
    target_amount: '',
    current_amount: '',
    deadline: '',
    color: '#c9a227',
});
const recurringForm = useForm({
    name: '',
    amount: '',
    type: 'expense' as string,
    category: '',
    description: '',
    frequency: 'monthly' as string,
    next_due_date: getYYYYMMDD(new Date()),
    color: '',
});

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
                message: `${formatCurrency(Number(data.amount))} recorded`,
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
                message: `${formatCurrency(Number(data.amount))} · ${data.category || 'Uncategorized'}`,
            });
        },
    });
};
const saveBudget = () => {
    if (!budgetForm.monthly_limit) return;
    budgetForm.post('/budgets', {
        onSuccess: () => {
            showBudgetModal.value = false;
            addToast({
                type: 'success',
                title: 'Budget Saved',
                message: `${formatCurrency(Number(budgetForm.monthly_limit))} monthly limit set`,
            });
        },
    });
};
const addGoal = () => {
    if (!goalForm.name || !goalForm.target_amount) return;
    goalForm.post('/financial-goals', {
        onSuccess: () => {
            goalForm.reset();
            goalForm.color = '#c9a227';
            showGoalModal.value = false;
            addToast({
                type: 'success',
                title: 'Goal Created',
                message: goalForm.name,
            });
        },
    });
};
const deleteGoal = async (id: number) => {
    const confirmed = await confirm({
        title: 'Delete this financial goal?',
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete(`/financial-goals/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Goal Deleted',
                message: 'Financial goal removed',
            });
        },
    });
};
const addRecurring = (data: any) => {
    recurringForm.name = data.name;
    recurringForm.amount = data.amount;
    recurringForm.type = data.type;
    recurringForm.category = data.category;
    recurringForm.frequency = data.frequency;
    recurringForm.next_due_date = data.next_due_date;
    recurringForm.color = data.color;

    if (!recurringForm.name || !recurringForm.amount) return;
    recurringForm.post('/recurring-transactions', {
        onSuccess: () => {
            recurringForm.reset();
            showRecurringModal.value = false;
            addToast({
                type: 'success',
                title: data.type === 'income' ? 'Income Added' : 'Bill Created',
                message: `${data.name} · ${formatCurrency(Number(data.amount))}`,
            });
        },
    });
};
const deleteEntry = async (id: number, type: 'income' | 'expense') => {
    const confirmed = await confirm({
        title: `Delete this ${type}?`,
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete(`/${type}s/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: type === 'income' ? 'Income Deleted' : 'Expense Deleted',
                message: 'Entry removed from history',
            });
        },
    });
};

const refreshDashboard = () => {
    router.reload({
        only: [
            'dashboard',
            'incomeEntries',
            'expenseEntries',
            'dailySpending',
            'expensesByCategory',
            'topExpense',
            'transactionStats',
            'recentActivity',
            'savingsStreak',
            'ytd',
            'budget',
            'financialGoals',
            'recurringIncomes',
            'upcomingBills',
            'accounts',
        ],
    });
};

const yearProgress = computed(() =>
    Math.round((props.ytd.dayOfYear / props.ytd.daysInYear) * 100),
);
const budgetUsedPct = computed(() =>
    props.budget
        ? Math.min(
              100,
              (props.dashboard.totalExpense / props.budget.monthly_limit) * 100,
          )
        : 0,
);
const budgetRemaining = computed(() =>
    props.budget
        ? props.budget.monthly_limit - props.dashboard.totalExpense
        : 0,
);
const daysLeftInMonth = computed(() => {
    const date = currentMonth.value;
    const today = new Date();
    const isCurrentMonth =
        date.getFullYear() === today.getFullYear() &&
        date.getMonth() === today.getMonth();
    const lastDay = new Date(
        date.getFullYear(),
        date.getMonth() + 1,
        0,
    ).getDate();

    return Math.max(
        1,
        lastDay - (isCurrentMonth ? today.getDate() : date.getDate()),
    );
});
const safeToSpendPerDay = computed(
    () => Math.max(0, budgetRemaining.value) / daysLeftInMonth.value,
);

const formatDate = (dateStr: string) => formatDateOnly(dateStr);
const formatBillCountdown = (daysUntil: number): string => {
    const days = Math.ceil(daysUntil);
    if (days === 0) return 'Today';
    if (days === 1) return 'Tomorrow';
    if (days < 0) return `${Math.abs(days)}d ago`;

    return `In ${days}d`;
};
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <DashboardSkeleton />
        </template>
        <template v-else>
            <PullToRefresh
                @refresh="refreshDashboard"
                class="relative h-full flex-1 overflow-x-auto p-3 pb-24 sm:p-8 md:pb-8"
            >
                <div class="flex flex-col gap-4 md:gap-6">
                    <!-- Onboarding Backdrop -->
                    <Transition
                        enter-active-class="transition-opacity duration-500"
                        enter-from-class="opacity-0"
                        leave-active-class="transition-opacity duration-500"
                        leave-to-class="opacity-0"
                    >
                        <div
                            v-if="showOnboarding && onboardingStep > 0"
                            aria-hidden="true"
                            class="pointer-events-auto fixed inset-0 z-[50] bg-black/80 backdrop-blur-[2px]"
                            @click="completeOnboarding"
                        ></div>
                    </Transition>

                    <!-- Onboarding Overlay (Non-modal) -->
                    <Teleport to="body">
                        <Transition
                            enter-active-class="transition duration-300 ease-out"
                            enter-from-class="opacity-0 scale-95"
                            leave-active-class="transition duration-200 ease-in"
                            leave-to-class="opacity-0 scale-95"
                        >
                            <div
                                v-if="showOnboarding"
                                :style="tooltipStyle"
                                class="fixed z-[200] w-full px-6 transition-colors duration-500 ease-in-out sm:px-0"
                            >
                                <div
                                    class="relative mx-auto max-w-full overflow-visible rounded-xl bg-card p-6 text-foreground shadow-lg"
                                >
                                    <!-- Arrow/Beak -->
                                    <div
                                        v-if="
                                            onboardingStep !== 1 &&
                                            onboardingStep !== 5
                                        "
                                        :class="[
                                            'absolute left-1/2 h-4 w-4 -translate-x-1/2 rotate-45 bg-card transition-colors duration-500',
                                            tooltipSide === 'top'
                                                ? '-top-2'
                                                : '-bottom-2',
                                        ]"
                                    ></div>

                                    <!-- Close button -->
                                    <button
                                        @click="completeOnboarding"
                                        aria-label="Dismiss onboarding"
                                        class="absolute top-4 right-4 text-muted-foreground transition-colors hover:text-foreground"
                                    >
                                        <X class="h-4 w-4" />
                                    </button>

                                    <div class="text-left">
                                        <!-- Step 1: Welcome -->
                                        <div
                                            v-if="onboardingStep === 1"
                                            class="animate-fade-up"
                                        >
                                            <h2
                                                class="mb-2 pr-6 text-xl font-bold"
                                            >
                                                Welcome to Dashboard
                                            </h2>
                                            <p
                                                class="text-sm leading-relaxed text-muted-foreground"
                                            >
                                                Let's take a quick tour of your
                                                new financial hub.
                                            </p>
                                        </div>

                                        <!-- Step 2: Monthly Performance -->
                                        <div
                                            v-if="onboardingStep === 2"
                                            class="animate-fade-up"
                                        >
                                            <h2
                                                class="mb-2 pr-6 text-xl font-bold"
                                            >
                                                Live Stats
                                            </h2>
                                            <p
                                                class="text-sm leading-relaxed text-muted-foreground"
                                            >
                                                Track your real-time performance
                                                and financial metrics.
                                            </p>
                                        </div>

                                        <!-- Step 3: Manage Wallets -->
                                        <div
                                            v-if="onboardingStep === 3"
                                            class="animate-fade-up"
                                        >
                                            <h2
                                                class="mb-2 pr-6 text-xl font-bold"
                                            >
                                                Account Wallets
                                            </h2>
                                            <p
                                                class="text-sm leading-relaxed text-muted-foreground"
                                            >
                                                Connect and manage your GCash,
                                                Maya, and Bank accounts.
                                            </p>
                                        </div>

                                        <!-- Step 4: Financial Health -->
                                        <div
                                            v-if="onboardingStep === 4"
                                            class="animate-fade-up"
                                        >
                                            <h2
                                                class="mb-2 pr-6 text-xl font-bold"
                                            >
                                                Health Score
                                            </h2>
                                            <p
                                                class="text-sm leading-relaxed text-muted-foreground"
                                            >
                                                See your financial wellbeing
                                                based on your spending habits.
                                            </p>
                                        </div>

                                        <!-- Step 5: Ready to Go -->
                                        <div
                                            v-if="onboardingStep === 5"
                                            class="animate-fade-up"
                                        >
                                            <h2
                                                class="mb-2 pr-6 text-xl font-bold"
                                            >
                                                You're All Set!
                                            </h2>
                                            <p
                                                class="text-sm leading-relaxed text-muted-foreground"
                                            >
                                                Ready to start tracking? Click
                                                Get Started to begin.
                                            </p>
                                        </div>

                                        <div
                                            class="mt-8 flex items-center justify-between"
                                        >
                                            <span
                                                class="shrink-0 text-xs font-bold whitespace-nowrap text-muted-foreground"
                                                >{{ onboardingStep }} of
                                                {{ totalOnboardingSteps }}</span
                                            >

                                            <div class="flex shrink-0 gap-2">
                                                <button
                                                    v-if="onboardingStep > 1"
                                                    @click="prevOnboardingStep"
                                                    class="rounded-lg border border-border px-4 py-2 text-xs font-bold whitespace-nowrap transition-colors hover:bg-muted"
                                                >
                                                    ← Previous
                                                </button>
                                                <Button
                                                    @click="nextOnboardingStep"
                                                    size="sm"
                                                    class="rounded-lg border-none bg-primary px-6 py-2 text-xs font-bold whitespace-nowrap text-primary-foreground transition-colors hover:bg-primary/90"
                                                >
                                                    {{
                                                        onboardingStep ===
                                                        totalOnboardingSteps
                                                            ? 'Get Started'
                                                            : 'Next →'
                                                    }}
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </Transition>
                    </Teleport>

                    <!-- Top Bento: Obsidian Total Balance Hero + Secondary KPI Cards -->
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                        <!-- Left: Obsidian Total Balance Hero Card -->
                        <div
                            :class="[
                                'animate-fade-up stagger-1 relative flex flex-col justify-between overflow-hidden rounded-3xl bg-gradient-to-b from-[#1a1a1c] to-[#0f1011] p-5 text-white shadow-sm ring-1 ring-white/10 ring-inset sm:p-6 lg:col-span-7',
                                highlightClass(1),
                            ]"
                        >
                            <!-- Header Row: Label, Month Picker & Privacy Toggle -->
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="text-xs font-medium text-[#a1a1aa]"
                                >
                                    Total balance
                                </span>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="showMonthPicker = true"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-3 py-1.5 text-xs font-medium text-white transition-colors hover:bg-white/10"
                                    >
                                        <span>{{
                                            fmtMonthYear(currentMonth)
                                        }}</span>
                                        <ChevronDown
                                            class="h-3.5 w-3.5 text-[#a1a1aa]"
                                        />
                                    </button>
                                    <button
                                        type="button"
                                        @click="hideBalances = !hideBalances"
                                        :aria-label="
                                            hideBalances
                                                ? 'Show balances'
                                                : 'Hide balances'
                                        "
                                        :title="
                                            hideBalances
                                                ? 'Show balances'
                                                : 'Hide balances'
                                        "
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-full border border-white/15 bg-white/5 text-[#a1a1aa] transition-colors hover:bg-white/10 hover:text-white"
                                    >
                                        <EyeOff
                                            v-if="hideBalances"
                                            class="h-3.5 w-3.5"
                                        />
                                        <Eye v-else class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <!-- Primary Figure & Net Worth Summary -->
                            <div class="my-5 sm:my-6">
                                <p
                                    class="font-display text-4xl leading-none font-semibold tracking-tight tabular-nums sm:text-5xl"
                                >
                                    <template v-if="hideBalances">
                                        ••••••
                                    </template>
                                    <template v-else>
                                        <span>{{
                                            totalBalanceParts.whole
                                        }}</span>
                                        <span class="text-white/45">{{
                                            totalBalanceParts.fraction
                                        }}</span>
                                    </template>
                                </p>
                                <div
                                    class="mt-3 flex flex-wrap items-center gap-x-2.5 gap-y-1.5 text-xs text-[#a1a1aa]"
                                >
                                    <template v-if="dashboard.netWorth !== 0">
                                        <span class="tabular-nums">
                                            Net worth
                                            <strong
                                                class="font-medium text-white"
                                            >
                                                {{
                                                    maskAmount(
                                                        formatCurrency(
                                                            animatedNetWorth,
                                                        ),
                                                    )
                                                }}
                                            </strong>
                                        </span>
                                        <span
                                            aria-hidden="true"
                                            class="text-white/20"
                                            >·</span
                                        >
                                    </template>
                                    <span>
                                        {{ accounts.length }}
                                        {{
                                            accounts.length === 1
                                                ? 'wallet'
                                                : 'wallets'
                                        }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full bg-white/10 px-2.5 py-0.5 text-[11px] font-medium text-white tabular-nums"
                                    >
                                        {{ animatedSR.toFixed(0) }}% saved
                                    </span>
                                </div>
                            </div>

                            <!-- Cashflow Ratio Bar & Actions -->
                            <div class="space-y-4">
                                <div>
                                    <div
                                        class="mb-1.5 flex items-center justify-between text-[11px] text-[#a1a1aa] tabular-nums"
                                    >
                                        <span>
                                            Inflow
                                            {{
                                                cashflowShare.empty
                                                    ? '0%'
                                                    : `${cashflowShare.incomePct}%`
                                            }}
                                        </span>
                                        <span>
                                            Outflow
                                            {{
                                                cashflowShare.empty
                                                    ? '0%'
                                                    : `${cashflowShare.expensePct}%`
                                            }}
                                        </span>
                                    </div>
                                    <div
                                        class="flex h-1.5 w-full overflow-hidden rounded-full bg-white/10"
                                    >
                                        <div
                                            v-if="!cashflowShare.empty"
                                            class="h-full bg-white transition-all duration-500"
                                            :style="{
                                                width: `${cashflowShare.incomePct}%`,
                                            }"
                                        ></div>
                                        <div
                                            v-if="!cashflowShare.empty"
                                            class="h-full bg-[#e26a65] transition-all duration-500"
                                            :style="{
                                                width: `${cashflowShare.expensePct}%`,
                                            }"
                                        ></div>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        @click="showExpenseModal = true"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2 text-xs font-semibold text-black transition-colors hover:bg-[#e4e4e7] active:scale-[0.98]"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                        Add Expense
                                    </button>
                                    <button
                                        type="button"
                                        @click="showIncomeModal = true"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-white/15 bg-white/5 px-4 py-2 text-xs font-medium text-white transition-colors hover:bg-white/10 active:scale-[0.98]"
                                    >
                                        <ArrowDownRight class="h-3.5 w-3.5" />
                                        Add Income
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Right: 3 Refined Secondary KPI Cards -->
                        <div
                            :class="[
                                'grid grid-cols-2 gap-3 sm:gap-4 lg:col-span-5',
                                highlightClass(2),
                                showOnboarding && onboardingStep === 2
                                    ? 'relative z-[100]'
                                    : '',
                            ]"
                        >
                            <!-- Monthly Income -->
                            <div
                                class="animate-fade-up stagger-2 flex flex-col justify-between rounded-2xl border border-border/60 bg-card p-4 shadow-xs transition-colors hover:border-border sm:p-5"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <p
                                        class="text-xs font-medium text-muted-foreground"
                                    >
                                        Monthly income
                                    </p>
                                    <span
                                        v-if="incomeChange != null"
                                        :class="[
                                            'inline-flex shrink-0 items-center gap-0.5 rounded-full px-2 py-0.5 text-[11px] font-medium tabular-nums',
                                            incomeChange >= 0
                                                ? 'bg-fin-gain/10 text-fin-gain'
                                                : 'bg-fin-loss/10 text-fin-loss',
                                        ]"
                                    >
                                        <component
                                            :is="
                                                incomeChange >= 0
                                                    ? ArrowUpRight
                                                    : ArrowDownRight
                                            "
                                            class="h-3 w-3"
                                        />
                                        {{ Math.abs(incomeChange).toFixed(1) }}%
                                    </span>
                                </div>
                                <div class="mt-4">
                                    <p
                                        class="font-display text-xl leading-none font-semibold tracking-tight text-foreground tabular-nums sm:text-2xl"
                                    >
                                        {{
                                            maskAmount(
                                                formatCurrency(animatedIncome),
                                            )
                                        }}
                                    </p>
                                    <p
                                        class="mt-1.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ transactionStats.incomeCount }}
                                        {{
                                            transactionStats.incomeCount === 1
                                                ? 'entry'
                                                : 'entries'
                                        }}
                                        this month
                                    </p>
                                </div>
                            </div>

                            <!-- Monthly Expenses -->
                            <div
                                class="animate-fade-up stagger-3 flex flex-col justify-between rounded-2xl border border-border/60 bg-card p-4 shadow-xs transition-colors hover:border-border sm:p-5"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <p
                                        class="text-xs font-medium text-muted-foreground"
                                    >
                                        Monthly expenses
                                    </p>
                                    <span
                                        v-if="expenseChange != null"
                                        :class="[
                                            'inline-flex shrink-0 items-center gap-0.5 rounded-full px-2 py-0.5 text-[11px] font-medium tabular-nums',
                                            expenseChange <= 0
                                                ? 'bg-fin-gain/10 text-fin-gain'
                                                : 'bg-fin-loss/10 text-fin-loss',
                                        ]"
                                    >
                                        <component
                                            :is="
                                                expenseChange <= 0
                                                    ? ArrowDownRight
                                                    : ArrowUpRight
                                            "
                                            class="h-3 w-3"
                                        />
                                        {{
                                            Math.abs(expenseChange).toFixed(1)
                                        }}%
                                    </span>
                                </div>
                                <div class="mt-4">
                                    <p
                                        class="font-display text-xl leading-none font-semibold tracking-tight text-foreground tabular-nums sm:text-2xl"
                                    >
                                        {{
                                            maskAmount(
                                                formatCurrency(animatedExpense),
                                            )
                                        }}
                                    </p>
                                    <div
                                        v-if="budgetPercent !== null"
                                        class="mt-2.5"
                                    >
                                        <div
                                            class="h-1 w-full overflow-hidden rounded-full bg-muted"
                                        >
                                            <div
                                                class="h-full rounded-full transition-all duration-500"
                                                :class="
                                                    budgetPercent >= 90
                                                        ? 'bg-fin-loss'
                                                        : 'bg-foreground/70'
                                                "
                                                :style="{
                                                    width: `${budgetPercent}%`,
                                                }"
                                            ></div>
                                        </div>
                                        <p
                                            class="mt-1 text-[11px] text-muted-foreground tabular-nums"
                                        >
                                            {{ budgetPercent }}% of budget
                                        </p>
                                    </div>
                                    <p
                                        v-else
                                        class="mt-1.5 text-[11px] text-muted-foreground"
                                    >
                                        {{ transactionStats.expenseCount }}
                                        {{
                                            transactionStats.expenseCount === 1
                                                ? 'entry'
                                                : 'entries'
                                        }}
                                        this month
                                    </p>
                                </div>
                            </div>

                            <!-- Monthly Net + Safe to Spend / Transactions -->
                            <div
                                class="animate-fade-up stagger-4 col-span-2 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border/60 bg-card p-4 shadow-xs transition-colors hover:border-border sm:p-5"
                            >
                                <div>
                                    <p
                                        class="text-xs font-medium text-muted-foreground"
                                    >
                                        Monthly net cashflow
                                    </p>
                                    <p
                                        :class="[
                                            'font-display mt-1.5 text-2xl leading-none font-semibold tracking-tight tabular-nums',
                                            dashboard.netIncome >= 0
                                                ? 'text-fin-gain'
                                                : 'text-fin-loss',
                                        ]"
                                    >
                                        {{
                                            maskAmount(
                                                formatCurrency(
                                                    animatedNetIncome,
                                                ),
                                            )
                                        }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <template
                                        v-if="
                                            intelligence?.payday
                                                ?.safe_to_spend_per_day != null
                                        "
                                    >
                                        <p
                                            class="text-xs font-medium text-muted-foreground"
                                        >
                                            Safe to spend / day
                                        </p>
                                        <p
                                            class="font-display mt-1.5 text-xl leading-none font-semibold text-foreground tabular-nums"
                                        >
                                            {{
                                                maskAmount(
                                                    formatCurrency(
                                                        intelligence.payday
                                                            .safe_to_spend_per_day,
                                                    ),
                                                )
                                            }}
                                        </p>
                                    </template>
                                    <template v-else>
                                        <p
                                            class="text-xs font-medium text-muted-foreground"
                                        >
                                            Transactions
                                        </p>
                                        <p
                                            class="font-display mt-1.5 text-xl leading-none font-semibold text-foreground tabular-nums"
                                        >
                                            {{ transactionStats.total }}
                                        </p>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sticky Month Selector Bar -->
                    <Transition
                        enter-active-class="transition-colors duration-300 ease-out"
                        enter-from-class="-translate-y-full opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition-colors duration-200 ease-in"
                        leave-from-class="translate-y-0 opacity-100"
                        leave-to-class="-translate-y-full opacity-0"
                    >
                        <div
                            v-if="showStickyMonth"
                            class="fixed top-14 right-0 left-0 z-40 flex items-center justify-center gap-2 border-b border-border/10 bg-background/80 py-2.5 backdrop-blur-xl supports-[backdrop-filter]:bg-background/60 md:top-16"
                        >
                            <button
                                @click="showMonthPicker = true"
                                class="inline-flex items-center gap-1.5 rounded-full border border-border/30 bg-card px-4 py-1.5 shadow-sm transition-colors hover:border-primary/40"
                            >
                                <span
                                    class="text-xs font-bold text-foreground"
                                    >{{ fmtMonthYear(currentMonth) }}</span
                                >
                                <ChevronDown
                                    class="h-3 w-3 text-muted-foreground"
                                />
                            </button>
                            <span
                                class="text-[11px] font-medium text-muted-foreground tabular-nums"
                                >·
                                {{ maskAmount(displayStats[0]?.value || '—') }}
                                in</span
                            >
                            <span
                                class="text-[11px] font-semibold text-foreground tabular-nums"
                                >{{
                                    maskAmount(displayStats[1]?.value || '—')
                                }}
                                out</span
                            >
                        </div>
                    </Transition>

                    <!-- Data quality notice -->
                    <div
                        v-if="intelligence?.dataQuality?.notes?.length"
                        class="flex items-start gap-2 rounded-2xl border border-fin-loss/25 bg-fin-loss/[0.04] p-3 text-[11px] leading-relaxed text-foreground"
                        role="status"
                    >
                        <AlertTriangle
                            class="mt-0.5 h-4 w-4 shrink-0 text-fin-loss"
                        />
                        <div class="space-y-0.5">
                            <p
                                v-for="note in intelligence.dataQuality.notes"
                                :key="note"
                            >
                                {{ note }}
                            </p>
                            <Link
                                href="/settings/currency"
                                class="inline-block font-bold text-primary hover:underline"
                                >Set exchange rates →</Link
                            >
                        </div>
                    </div>

                    <!-- Payday Intelligence summary -->
                    <Link
                        v-if="intelligence?.payday"
                        href="/payday"
                        class="surface-card premium-hover animate-fade-up stagger-4 group block rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="rounded-lg bg-primary/10 p-1.5 text-primary"
                                >
                                    <Banknote class="h-4 w-4" />
                                </span>
                                <div>
                                    <h2
                                        class="font-display text-sm font-bold text-foreground"
                                    >
                                        Payday Intelligence
                                    </h2>
                                    <p
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        <template
                                            v-if="
                                                intelligence.payday.has_schedule
                                            "
                                        >
                                            Next payday
                                            {{
                                                intelligence.payday.next_payday
                                                    ? formatDateOnly(
                                                          intelligence.payday
                                                              .next_payday,
                                                          {
                                                              month: 'short',
                                                              day: 'numeric',
                                                          },
                                                      )
                                                    : '—'
                                            }}
                                            ·
                                            {{
                                                intelligence.payday
                                                    .days_until === 0
                                                    ? 'today'
                                                    : `in ${intelligence.payday.days_until} day${intelligence.payday.days_until === 1 ? '' : 's'}`
                                            }}
                                        </template>
                                        <template v-else>
                                            Set up your payday schedule to
                                            unlock safe-to-spend
                                        </template>
                                    </p>
                                </div>
                            </div>
                            <span
                                class="rounded-full px-2 py-0.5 text-[8px] font-bold"
                                :class="
                                    intelligence.payday.risk === 'high'
                                        ? 'bg-fin-loss/12 text-fin-loss'
                                        : intelligence.payday.risk === 'low'
                                          ? 'bg-fin-gain/12 text-fin-gain'
                                          : 'bg-primary/12 text-primary'
                                "
                            >
                                {{
                                    intelligence.payday.risk === 'high'
                                        ? 'Shortfall risk'
                                        : intelligence.payday.risk === 'low'
                                          ? 'On track'
                                          : intelligence.payday.risk ===
                                              'medium'
                                            ? 'Tight'
                                            : 'Not set'
                                }}
                            </span>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <div
                                class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                            >
                                <p
                                    class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                                >
                                    <ShieldCheck class="h-3 w-3" /> Safe / day
                                </p>
                                <p
                                    class="mt-1 font-mono text-sm font-bold text-primary"
                                >
                                    {{
                                        intelligence.payday
                                            .safe_to_spend_per_day !== null
                                            ? formatCurrency(
                                                  intelligence.payday
                                                      .safe_to_spend_per_day,
                                              )
                                            : '—'
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                            >
                                <p
                                    class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                                >
                                    <Wallet class="h-3 w-3" /> Available
                                </p>
                                <p
                                    class="mt-1 font-mono text-sm font-bold text-foreground"
                                >
                                    {{
                                        formatCurrency(
                                            intelligence.payday
                                                .available_balance,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                            >
                                <p
                                    class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                                >
                                    <CalendarClock class="h-3 w-3" /> Bills
                                    before
                                </p>
                                <p
                                    class="mt-1 font-mono text-sm font-bold text-fin-loss"
                                >
                                    {{
                                        formatCurrency(
                                            intelligence.payday
                                                .obligations_total,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                            >
                                <p
                                    class="flex items-center gap-1 text-[9px] font-semibold text-muted-foreground"
                                >
                                    <PiggyBank class="h-3 w-3" /> Reserved
                                </p>
                                <p
                                    class="mt-1 font-mono text-sm font-bold text-foreground"
                                >
                                    {{
                                        formatCurrency(
                                            intelligence.payday
                                                .required_savings_before_payday +
                                                intelligence.payday.buffer,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="mt-3 flex items-center justify-between gap-2 text-[10px] font-semibold text-primary"
                        >
                            <span
                                >Open Payday Intelligence
                                <ArrowRight class="inline h-3 w-3"
                            /></span>
                            <span
                                v-if="
                                    intelligence.payday.warnings?.length &&
                                    intelligence.payday.has_schedule
                                "
                                class="flex items-center gap-1 text-[9px] text-muted-foreground"
                            >
                                <Info class="h-3 w-3" />
                                {{ intelligence.payday.warnings[0] }}
                            </span>
                        </div>
                    </Link>

                    <!-- Financial Intelligence -->
                    <div
                        class="animate-fade-up stagger-4 grid min-w-0 gap-3 sm:gap-4 lg:grid-cols-3"
                    >
                        <!-- AI Insights -->
                        <div
                            class="surface-card min-w-0 rounded-2xl p-4 sm:rounded-[20px] sm:p-5 lg:col-span-2"
                        >
                            <div
                                class="mb-3 flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="rounded-lg bg-primary/10 p-1.5 text-primary"
                                    >
                                        <Sparkles class="h-4 w-4" />
                                    </span>
                                    <div>
                                        <h2
                                            class="font-display text-sm font-bold text-foreground"
                                        >
                                            Your Financial Intelligence
                                        </h2>
                                        <p
                                            class="text-[10px] text-muted-foreground"
                                        >
                                            Generated from your recorded data
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <Link
                                        href="/insights"
                                        class="text-[10px] font-semibold text-primary hover:underline sm:text-[11px]"
                                        >View all</Link
                                    >
                                    <Link
                                        href="/copilot"
                                        class="inline-flex items-center gap-1 rounded-full bg-primary px-2.5 py-1 text-[10px] font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                                    >
                                        <Sparkles class="h-3 w-3" />
                                        Ask Copilot
                                    </Link>
                                </div>
                            </div>

                            <div
                                v-if="intelligence?.insights?.length"
                                class="space-y-2"
                            >
                                <Link
                                    v-for="insight in intelligence.insights.slice(
                                        0,
                                        3,
                                    )"
                                    :key="insight.id"
                                    :href="insight.action_url || '/insights'"
                                    class="group flex items-start gap-2.5 rounded-xl border border-border/40 bg-muted/20 p-2.5 transition-colors hover:border-primary/30 hover:bg-card"
                                >
                                    <span
                                        class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-card text-primary ring-1 ring-border/50"
                                        :class="
                                            insight.severity === 'danger'
                                                ? 'text-fin-loss'
                                                : insight.severity === 'warning'
                                                  ? 'text-primary'
                                                  : insight.severity ===
                                                      'success'
                                                    ? 'text-fin-gain'
                                                    : 'text-muted-foreground'
                                        "
                                    >
                                        <component
                                            :is="
                                                insight.severity === 'danger' ||
                                                insight.severity === 'warning'
                                                    ? AlertCircle
                                                    : insight.type ===
                                                        'forecast'
                                                      ? TrendingDown
                                                      : insight.type ===
                                                          'savings'
                                                        ? TrendingUp
                                                        : Lightbulb
                                            "
                                            class="h-3.5 w-3.5"
                                        />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate text-[11px] font-bold text-foreground sm:text-xs"
                                            >{{ insight.title }}</span
                                        >
                                        <span
                                            class="line-clamp-2 block text-[10px] leading-snug text-muted-foreground"
                                            >{{ insight.message }}</span
                                        >
                                    </span>
                                    <ArrowRight
                                        class="mt-1 h-3 w-3 shrink-0 text-muted-foreground/50 transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
                                    />
                                </Link>
                            </div>
                            <div
                                v-else
                                class="flex flex-col items-start gap-1 rounded-xl border border-dashed border-border/60 p-3"
                            >
                                <p
                                    class="text-[11px] font-bold text-foreground"
                                >
                                    No insights yet
                                </p>
                                <p class="text-[10px] text-muted-foreground">
                                    Add income and expenses to see explainable
                                    insights about your spending.
                                </p>
                            </div>
                        </div>

                        <!-- Forecast summary -->
                        <div
                            class="surface-card flex min-w-0 flex-col rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
                        >
                            <div
                                class="mb-3 flex items-center justify-between gap-2"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="rounded-lg bg-primary/10 p-1.5 text-primary"
                                    >
                                        <TrendingDown class="h-4 w-4" />
                                    </span>
                                    <div>
                                        <h2
                                            class="font-display text-sm font-bold text-foreground"
                                        >
                                            Cash Flow Forecast
                                        </h2>
                                        <p
                                            class="text-[10px] text-muted-foreground"
                                        >
                                            Next
                                            {{
                                                intelligence?.forecast?.days ??
                                                30
                                            }}
                                            days ·
                                            {{
                                                intelligence?.forecast
                                                    ?.confidence_label ??
                                                'estimate'
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[8px] font-bold"
                                    :class="
                                        intelligence?.forecast?.risk === 'high'
                                            ? 'bg-fin-loss/12 text-fin-loss'
                                            : intelligence?.forecast?.risk ===
                                                'medium'
                                              ? 'bg-primary/12 text-primary'
                                              : 'bg-fin-gain/12 text-fin-gain'
                                    "
                                >
                                    {{
                                        intelligence?.forecast?.risk === 'high'
                                            ? 'At risk'
                                            : intelligence?.forecast?.risk ===
                                                'medium'
                                              ? 'Watch'
                                              : 'Stable'
                                    }}
                                </span>
                            </div>
                            <div class="space-y-1.5 text-[11px]">
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted-foreground"
                                        >Projected balance</span
                                    >
                                    <span
                                        class="font-mono font-bold text-foreground"
                                        >{{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.projected_balance ?? 0,
                                            )
                                        }}</span
                                    >
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted-foreground"
                                        >Expected income</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-fin-gain"
                                        >{{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.expected_income ?? 0,
                                            )
                                        }}</span
                                    >
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted-foreground"
                                        >Expected expenses</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-fin-loss"
                                        >{{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.expected_expenses ?? 0,
                                            )
                                        }}</span
                                    >
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted-foreground"
                                        >Fixed bills</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-foreground"
                                    >
                                        {{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.fixed_expenses ?? 0,
                                            )
                                        }}
                                    </span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted-foreground"
                                        >Variable spending</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-foreground"
                                    >
                                        {{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.variable_expenses ?? 0,
                                            )
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="flex justify-between gap-2 border-t border-border/30 pt-1.5"
                                >
                                    <span class="text-muted-foreground"
                                        >Lowest projected</span
                                    >
                                    <span
                                        class="font-mono font-bold text-foreground"
                                        >{{
                                            formatCurrency(
                                                intelligence?.forecast
                                                    ?.lowest_balance ?? 0,
                                            )
                                        }}</span
                                    >
                                </div>
                            </div>
                            <p
                                v-if="
                                    intelligence?.forecast
                                        ?.negative_balance_dates?.length
                                "
                                class="mt-2.5 rounded-lg border border-fin-loss/25 bg-fin-loss/[0.05] px-2.5 py-1.5 text-[9px] leading-snug font-semibold text-fin-loss"
                            >
                                Possible negative balance on
                                {{
                                    formatDateOnly(
                                        intelligence.forecast
                                            .negative_balance_dates[0],
                                        {
                                            month: 'short',
                                            day: 'numeric',
                                        },
                                    )
                                }}
                            </p>
                            <div
                                class="mt-auto flex items-center justify-between gap-2 pt-3"
                            >
                                <Link
                                    href="/forecast"
                                    class="inline-flex items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                                >
                                    Open forecast
                                    <ArrowRight class="h-3 w-3" />
                                </Link>
                                <Link
                                    href="/simulator"
                                    class="text-[10px] font-semibold text-muted-foreground hover:text-primary"
                                    >Simulate →</Link
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Wallet Cards Strip -->
                    <div
                        v-if="accounts?.length"
                        :class="[
                            'animate-fade-up stagger-3',
                            highlightClass(3),
                            showOnboarding && onboardingStep === 3
                                ? 'relative z-[100]'
                                : '',
                        ]"
                    >
                        <div
                            class="mb-2 flex w-full items-center justify-between px-1"
                        >
                            <button
                                @click="toggleSection('wallets')"
                                class="group flex items-center gap-2"
                            >
                                <p
                                    class="font-sans text-[9px] font-bold text-muted-foreground/80 sm:text-[10px]"
                                >
                                    My Wallets
                                </p>
                                <ChevronDown
                                    class="h-3.5 w-3.5 text-muted-foreground/50 transition-transform duration-200"
                                    :class="
                                        sectionStates.wallets
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                            <Link
                                href="/wallets"
                                class="text-[9px] font-semibold text-primary hover:underline sm:text-[10px]"
                                >View all</Link
                            >
                        </div>
                        <div
                            v-show="!sectionStates.wallets"
                            class="scrollbar-hide flex snap-x snap-mandatory gap-2.5 overflow-x-auto pb-2"
                        >
                            <div
                                v-for="account in accounts"
                                :key="account.id"
                                class="group relative w-48 flex-shrink-0 cursor-default snap-start overflow-hidden rounded-2xl p-3.5 text-white shadow-lg transition-colors duration-300 hover:shadow-xl sm:w-65 sm:rounded-2xl sm:p-5"
                                :style="{
                                    background: walletGradient(
                                        account.type,
                                        account.color,
                                    ),
                                }"
                            >
                                <!-- Card pattern -->
                                <div
                                    class="pointer-events-none absolute inset-0 opacity-[0.06]"
                                >
                                    <div
                                        class="absolute top-2 right-2 h-16 w-16 rounded-full border-2 border-white"
                                    ></div>
                                    <div
                                        class="absolute -bottom-6 -left-6 h-24 w-24 rounded-full border-2 border-white"
                                    ></div>
                                </div>
                                <div class="relative z-10">
                                    <div class="mb-3.5">
                                        <p
                                            class="mb-0.5 text-[7px] font-bold opacity-60 sm:text-[8px]"
                                        >
                                            {{
                                                account.holder_name || 'Account'
                                            }}
                                        </p>
                                        <h3
                                            class="text-xs leading-none font-semibold sm:text-sm"
                                        >
                                            {{ account.name }}
                                        </h3>
                                    </div>

                                    <p
                                        class="mb-1.5 flex flex-wrap items-center gap-1.5 font-mono text-base leading-none font-semibold sm:text-xl"
                                    >
                                        {{
                                            formatCurrency(
                                                account.balance,
                                                account.currency,
                                            )
                                        }}
                                        <span
                                            v-if="
                                                account.currency &&
                                                account.currency !==
                                                    (
                                                        intelligence?.payday as any
                                                    )?.currency
                                            "
                                            class="rounded-full bg-white/20 px-1.5 py-0.5 font-sans text-[7px] font-bold"
                                            >{{ account.currency }}</span
                                        >
                                    </p>
                                    <p
                                        v-if="account.converted === false"
                                        class="mb-1 text-[8px] font-semibold text-amber-100"
                                    >
                                        Excluded from total — add exchange rate
                                    </p>

                                    <div
                                        class="mb-3 flex items-center gap-1.5 opacity-90"
                                    >
                                        <div class="rounded-md bg-white/20 p-1">
                                            <component
                                                :is="walletIcon(account.type)"
                                                class="h-2.5 w-2.5"
                                            />
                                        </div>
                                        <span
                                            class="text-[7px] font-bold sm:text-[8px]"
                                            >{{
                                                walletLabel(account.type)
                                            }}</span
                                        >
                                        <span
                                            v-if="account.last4"
                                            class="ml-1.5 font-mono text-[7px] opacity-70 sm:text-[8px]"
                                            >•••• {{ account.last4 }}</span
                                        >
                                    </div>

                                    <div
                                        class="mt-2 flex items-center gap-1.5 border-t border-border/40 pt-2"
                                    >
                                        <span
                                            class="px-1.2 py-0.3 inline-flex items-center gap-0.5 rounded-full bg-white/15 text-[8px] font-bold sm:text-[9px]"
                                        >
                                            <ArrowDownRight class="h-2 w-2" />
                                            {{
                                                formatCurrency(
                                                    account.month_income,
                                                    account.currency,
                                                )
                                            }}
                                        </span>
                                        <span
                                            class="px-1.2 py-0.3 inline-flex items-center gap-0.5 rounded-full bg-white/15 text-[8px] font-bold sm:text-[9px]"
                                        >
                                            <ArrowUpRight class="h-2 w-2" />
                                            {{
                                                formatCurrency(
                                                    account.month_expense,
                                                    account.currency,
                                                )
                                            }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <!-- Add wallet card -->
                            <Link
                                href="/wallets"
                                class="flex w-25 flex-shrink-0 cursor-pointer snap-start flex-col items-center justify-center rounded-2xl border-2 border-dashed border-border/40 bg-card/10 text-muted-foreground transition-colors hover:border-primary/50 hover:text-primary sm:w-30 sm:rounded-2xl"
                            >
                                <Plus class="mb-1 h-4 w-4 sm:h-5 sm:w-5" />
                                <span
                                    class="text-[9px] font-bold sm:text-[10px]"
                                    >Add Wallet</span
                                >
                            </Link>
                        </div>
                    </div>

                    <!-- Incomes Cards Strip -->
                    <div
                        v-if="recurringIncomes?.length"
                        class="animate-fade-up stagger-3"
                    >
                        <div
                            class="mb-2 flex w-full items-center justify-between px-1"
                        >
                            <button
                                @click="toggleSection('incomes')"
                                class="group flex items-center gap-2"
                            >
                                <p
                                    class="font-sans text-[9px] font-bold text-muted-foreground/80 sm:text-[10px]"
                                >
                                    Monthly Incomes
                                </p>
                                <ChevronDown
                                    class="h-3.5 w-3.5 text-muted-foreground/50 transition-transform duration-200"
                                    :class="
                                        sectionStates.incomes
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                            <Link
                                href="/incomes"
                                class="text-[9px] font-semibold text-primary hover:underline sm:text-[10px]"
                                >View all</Link
                            >
                        </div>
                        <div
                            v-show="!sectionStates.incomes"
                            class="scrollbar-hide flex snap-x snap-mandatory gap-2.5 overflow-x-auto pb-2"
                        >
                            <div
                                v-for="income in recurringIncomes"
                                :key="income.id"
                                class="group relative w-44 flex-shrink-0 cursor-default snap-start overflow-hidden rounded-2xl p-3.5 text-white shadow-md transition-colors duration-300 hover:shadow-lg sm:w-60 sm:rounded-2xl"
                                :style="{
                                    background: simpleGradient(
                                        income.color,
                                        '#3c4d3d',
                                    ),
                                }"
                            >
                                <div class="relative z-10">
                                    <div
                                        class="mb-3 flex items-center justify-between"
                                    >
                                        <div class="flex items-center gap-1.5">
                                            <div
                                                class="rounded-lg bg-white/20 p-1.5"
                                            >
                                                <Wallet class="h-3 w-3" />
                                            </div>
                                            <span
                                                class="max-w-18 truncate text-[8px] font-bold opacity-90 sm:max-w-20 sm:text-[9px]"
                                                >{{ income.name }}</span
                                            >
                                        </div>
                                        <span
                                            class="px-1.2 py-0.3 rounded-full bg-white/20 text-[7px] font-semibold sm:text-[8px]"
                                            >Active</span
                                        >
                                    </div>

                                    <p
                                        class="font-mono text-base leading-none font-semibold sm:text-lg"
                                    >
                                        +{{ formatCurrency(income.amount) }}
                                    </p>

                                    <div
                                        class="mt-3 flex items-center justify-between border-t border-border/40 pt-2"
                                    >
                                        <p
                                            class="text-[8px] font-bold opacity-80 sm:text-[9px]"
                                        >
                                            {{ income.frequency }}
                                        </p>
                                        <p
                                            class="font-mono text-[8px] font-bold opacity-70 sm:text-[9px]"
                                        >
                                            {{
                                                formatDate(income.next_due_date)
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <!-- Add income card -->
                            <Link
                                href="/incomes"
                                class="flex w-25 flex-shrink-0 cursor-pointer snap-start flex-col items-center justify-center rounded-2xl border-2 border-dashed border-border/60 bg-card text-muted-foreground shadow-sm transition-colors hover:border-primary/50 hover:text-primary sm:w-30 sm:rounded-2xl"
                            >
                                <Plus class="mb-1 h-4 w-4 sm:h-5 sm:w-5" />
                                <span
                                    class="text-[9px] font-bold sm:text-[10px]"
                                    >Add Income</span
                                >
                            </Link>
                        </div>
                    </div>

                    <!-- Bills Cards Strip -->
                    <div
                        v-if="upcomingBills?.length"
                        class="animate-fade-up stagger-4"
                    >
                        <div
                            class="mb-2 flex w-full items-center justify-between px-1"
                        >
                            <button
                                @click="toggleSection('bills')"
                                class="group flex items-center gap-2"
                            >
                                <p
                                    class="font-sans text-[9px] font-bold text-muted-foreground/80 sm:text-[10px]"
                                >
                                    My Bills
                                </p>
                                <ChevronDown
                                    class="h-3.5 w-3.5 text-muted-foreground/50 transition-transform duration-200"
                                    :class="
                                        sectionStates.bills ? 'rotate-180' : ''
                                    "
                                />
                            </button>
                            <Link
                                href="/bills"
                                class="text-[9px] font-semibold text-primary hover:underline sm:text-[10px]"
                                >View all</Link
                            >
                        </div>
                        <div
                            v-show="!sectionStates.bills"
                            class="scrollbar-hide flex snap-x snap-mandatory gap-2.5 overflow-x-auto pb-2"
                        >
                            <div
                                v-for="bill in upcomingBills"
                                :key="bill.id"
                                class="group relative w-44 flex-shrink-0 cursor-default snap-start overflow-hidden rounded-2xl p-3.5 text-white shadow-md transition-colors duration-300 hover:shadow-lg sm:w-60 sm:rounded-2xl"
                                :style="{
                                    background: simpleGradient(
                                        bill.color,
                                        '#b93a36',
                                    ),
                                }"
                            >
                                <div class="relative z-10">
                                    <div
                                        class="mb-3 flex items-center justify-between"
                                    >
                                        <div class="flex items-center gap-1.5">
                                            <div
                                                class="rounded-lg bg-white/20 p-1.5"
                                            >
                                                <CalendarClock
                                                    class="h-3 w-3"
                                                />
                                            </div>
                                            <span
                                                class="max-w-18 truncate text-[8px] font-bold opacity-90 sm:max-w-20 sm:text-[9px]"
                                                >{{ bill.name }}</span
                                            >
                                        </div>
                                        <span
                                            class="px-1.2 py-0.3 rounded-full bg-white/20 text-[7px] font-semibold sm:text-[8px]"
                                            >{{
                                                formatBillCountdown(
                                                    bill.days_until,
                                                )
                                            }}</span
                                        >
                                    </div>

                                    <p
                                        class="font-mono text-base leading-none font-semibold sm:text-lg"
                                    >
                                        {{ formatCurrency(bill.amount) }}
                                    </p>

                                    <div
                                        class="mt-3 flex items-center justify-between border-t border-border/40 pt-2"
                                    >
                                        <p
                                            class="text-[8px] font-bold opacity-80 sm:text-[9px]"
                                        >
                                            {{ bill.frequency }}
                                        </p>
                                        <p
                                            class="font-mono text-[8px] font-bold opacity-70 sm:text-[9px]"
                                        >
                                            {{ formatDate(bill.next_due_date) }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <!-- Add bill card -->
                            <Link
                                href="/bills"
                                class="flex w-25 flex-shrink-0 cursor-pointer snap-start flex-col items-center justify-center rounded-2xl border-2 border-dashed border-border/60 bg-card text-muted-foreground shadow-sm transition-colors hover:border-primary/50 hover:text-primary sm:w-30 sm:rounded-2xl"
                            >
                                <Plus class="mb-1 h-4 w-4 sm:h-5 sm:w-5" />
                                <span
                                    class="text-[9px] font-bold sm:text-[10px]"
                                    >Add Bill</span
                                >
                            </Link>
                        </div>
                    </div>

                    <!-- Transaction Chips + Income vs Expense Bar -->
                    <div class="animate-fade-up stagger-5 grid gap-3 sm:gap-4">
                        <!-- Income vs Expense Comparison Bar -->
                        <div
                            class="surface-card rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
                        >
                            <p
                                class="mb-1.5 font-sans text-[8px] font-semibold text-muted-foreground sm:text-[9px]"
                            >
                                Income vs Expenses
                            </p>
                            <div
                                class="flex h-1.5 overflow-hidden rounded-full bg-muted/30 sm:h-2"
                            >
                                <div
                                    class="rounded-l-full bg-fin-gain transition-colors duration-700"
                                    :style="{
                                        width:
                                            (props.dashboard.totalIncome +
                                                props.dashboard.totalExpense >
                                            0
                                                ? (props.dashboard.totalIncome /
                                                      (props.dashboard
                                                          .totalIncome +
                                                          props.dashboard
                                                              .totalExpense)) *
                                                  100
                                                : 50) + '%',
                                    }"
                                ></div>
                                <div
                                    class="flex-1 rounded-r-full bg-fin-loss transition-colors duration-700"
                                ></div>
                            </div>
                            <div
                                class="mt-1 flex justify-between font-mono text-[8px] font-semibold sm:text-[9px]"
                            >
                                <span class="text-fin-gain">{{
                                    formatCurrency(animatedIncome)
                                }}</span>
                                <span class="text-fin-loss">{{
                                    formatCurrency(animatedExpense)
                                }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Rings Row: Savings + Health + Year Progress -->
                    <div
                        :class="[
                            'animate-fade-up stagger-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3',
                            showOnboarding && onboardingStep === 4
                                ? 'relative z-[100]'
                                : '',
                        ]"
                    >
                        <!-- Savings Rate Ring -->
                        <div
                            class="surface-card flex flex-col items-center justify-center rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                        >
                            <p
                                class="mb-2 font-sans text-[9px] font-semibold text-muted-foreground sm:mb-3 sm:text-[10px]"
                            >
                                Savings Rate
                            </p>
                            <div class="relative h-20 w-20 sm:h-24 sm:w-24">
                                <svg
                                    class="h-full w-full -rotate-90"
                                    viewBox="0 0 120 120"
                                >
                                    <circle
                                        cx="60"
                                        cy="60"
                                        :r="R"
                                        fill="none"
                                        class="stroke-border/30"
                                        stroke-width="8"
                                    />
                                    <circle
                                        cx="60"
                                        cy="60"
                                        :r="R"
                                        fill="none"
                                        :stroke="
                                            savingsRate >= 0
                                                ? 'oklch(0.76 0.16 162)'
                                                : 'oklch(0.62 0.22 18)'
                                        "
                                        stroke-width="8"
                                        stroke-linecap="round"
                                        :stroke-dasharray="C"
                                        :stroke-dashoffset="ringOffset"
                                        class="transition-colors duration-1000 ease-out"
                                    />
                                </svg>
                                <div
                                    class="absolute inset-0 flex items-center justify-center"
                                >
                                    <span
                                        class="font-bolder font-mono text-base sm:text-lg"
                                        :class="
                                            savingsRate >= 0
                                                ? 'text-fin-gain'
                                                : 'text-fin-loss'
                                        "
                                        >{{ animatedSR.toFixed(0) }}%</span
                                    >
                                </div>
                            </div>
                            <p
                                class="mt-1.5 text-center font-sans text-[8px] text-muted-foreground sm:text-[10px]"
                            >
                                {{
                                    savingsRate >= 20
                                        ? 'Great job!'
                                        : savingsRate >= 0
                                          ? 'Room to improve'
                                          : 'Over budget'
                                }}
                            </p>
                        </div>

                        <!-- Health Score Gauge -->
                        <div
                            :class="[
                                'surface-card flex flex-col items-center justify-center rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4',
                                highlightClass(4),
                            ]"
                        >
                            <p
                                class="mb-2 font-sans text-[9px] font-semibold text-muted-foreground sm:mb-3 sm:text-[10px]"
                            >
                                Financial Health
                            </p>
                            <div class="relative h-20 w-20 sm:h-24 sm:w-24">
                                <svg
                                    class="h-full w-full -rotate-90"
                                    viewBox="0 0 120 120"
                                >
                                    <circle
                                        cx="60"
                                        cy="60"
                                        :r="R"
                                        fill="none"
                                        class="stroke-border/30"
                                        stroke-width="8"
                                    />
                                    <circle
                                        cx="60"
                                        cy="60"
                                        :r="R"
                                        fill="none"
                                        :stroke="healthColor"
                                        stroke-width="8"
                                        stroke-linecap="round"
                                        :stroke-dasharray="C"
                                        :stroke-dashoffset="healthOffset"
                                        class="transition-colors duration-1000 ease-out"
                                    />
                                </svg>
                                <div
                                    class="absolute inset-0 flex items-center justify-center"
                                >
                                    <span
                                        class="font-bolder font-mono text-base sm:text-lg"
                                        >{{ animatedHS.toFixed(0) }}</span
                                    >
                                </div>
                            </div>
                            <p
                                class="mt-1.5 text-center font-sans text-[8px] font-semibold sm:text-[10px]"
                                :style="{ color: healthColor }"
                            >
                                {{ healthLabel }}
                            </p>
                            <p
                                class="mt-1 px-2 text-center text-[7px] leading-tight font-medium text-muted-foreground sm:text-[9px]"
                            >
                                {{ healthSummary }}
                            </p>
                        </div>

                        <!-- Year Progress -->
                        <div
                            class="surface-card col-span-2 rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4 lg:col-span-1"
                        >
                            <p
                                class="mb-2 font-sans text-[9px] font-semibold text-muted-foreground sm:text-[10px]"
                            >
                                Year Progress
                            </p>
                            <div
                                class="mb-2 h-1.5 w-full overflow-hidden rounded-full bg-muted/30 sm:mb-3 sm:h-2"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-colors duration-700"
                                    :style="{ width: yearProgress + '%' }"
                                ></div>
                            </div>
                            <p
                                class="mb-2 font-sans text-[8px] text-muted-foreground sm:mb-3 sm:text-[10px]"
                            >
                                {{ yearProgress }}% of
                                {{ new Date(selectedDate).getFullYear() }}
                                complete
                            </p>
                            <div class="space-y-1">
                                <div
                                    class="flex justify-between font-sans text-[8px] sm:text-[10px]"
                                >
                                    <span class="text-muted-foreground"
                                        >YTD Income</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-fin-gain"
                                        >{{ formatCurrency(ytd.income) }}</span
                                    >
                                </div>
                                <div
                                    class="flex justify-between font-sans text-[8px] sm:text-[10px]"
                                >
                                    <span class="text-muted-foreground"
                                        >YTD Expenses</span
                                    >
                                    <span
                                        class="font-mono font-semibold text-fin-loss"
                                        >{{ formatCurrency(ytd.expense) }}</span
                                    >
                                </div>
                                <div
                                    class="flex justify-between border-t border-border/30 pt-1 font-sans text-[8px] sm:text-[10px]"
                                >
                                    <span class="font-semibold text-foreground"
                                        >YTD Net</span
                                    >
                                    <span
                                        :class="[
                                            'font-mono font-bold',
                                            ytd.net >= 0
                                                ? 'text-fin-gain'
                                                : 'text-fin-loss',
                                        ]"
                                        >{{ formatCurrency(ytd.net) }}</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sparkline + Top Expense + Streak -->
                    <div
                        class="animate-fade-up stagger-5 grid w-full min-w-0 gap-3 sm:gap-4 md:grid-cols-3"
                    >
                        <!-- Daily Spending Sparkline -->
                        <div
                            class="surface-card w-full min-w-0 overflow-hidden rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4 md:col-span-2"
                        >
                            <h2
                                class="font-display text-xs font-bold text-foreground sm:text-sm"
                            >
                                Daily Spending
                            </h2>
                            <p
                                class="mb-2 font-sans text-[8px] text-muted-foreground sm:mb-3 sm:text-[10px]"
                            >
                                {{ fmtMonthYear(currentMonth) }}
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
                            <div
                                v-else
                                class="flex h-24 items-center justify-center sm:h-32"
                            >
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
                        <div
                            class="grid min-w-0 grid-cols-2 gap-3 md:block md:space-y-3"
                        >
                            <!-- Top Expense Spotlight -->
                            <div
                                v-if="topExpense"
                                class="surface-card rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                            >
                                <div
                                    class="mb-1.5 flex items-center gap-1.5 sm:mb-2"
                                >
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

                            <!-- Spending Streak -->
                            <div
                                class="surface-card rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                            >
                                <div
                                    class="mb-1.5 flex items-center gap-1.5 sm:mb-2"
                                >
                                    <Flame
                                        class="h-3 w-3 text-primary sm:h-3.5 sm:w-3.5"
                                    />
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
                                    consecutive month{{
                                        savingsStreak !== 1 ? 's' : ''
                                    }}
                                    saving
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Monthly Budget -->
                    <div
                        class="surface-card premium-hover animate-fade-up stagger-5 rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="rounded-lg bg-primary/10 p-1.5">
                                    <Target class="h-4 w-4 text-primary" />
                                </span>
                                <div>
                                    <h2
                                        class="font-display text-sm font-bold text-foreground"
                                    >
                                        Monthly budget
                                    </h2>
                                    <p
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        {{ fmtMonthYear(currentMonth) }}
                                    </p>
                                </div>
                            </div>
                            <button
                                v-if="budget"
                                type="button"
                                @click="showBudgetModal = true"
                                class="text-xs font-semibold text-primary hover:underline"
                            >
                                Edit
                            </button>
                        </div>

                        <template v-if="budget">
                            <div class="mb-2 flex items-center justify-between">
                                <p
                                    class="font-mono text-xs text-muted-foreground sm:text-[13px]"
                                >
                                    {{ formatCurrency(animatedExpense) }} of
                                    {{ formatCurrency(budget.monthly_limit) }}
                                </p>
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-bold',
                                        budgetUsedPct > 100
                                            ? 'bg-fin-loss/12 text-fin-loss'
                                            : budgetUsedPct > 80
                                              ? 'bg-primary/12 text-primary'
                                              : 'bg-fin-gain/12 text-fin-gain',
                                    ]"
                                >
                                    {{ budgetUsedPct.toFixed(0) }}% used
                                </span>
                            </div>
                            <div
                                class="h-2.5 w-full overflow-hidden rounded-full bg-muted/30"
                            >
                                <div
                                    class="h-full rounded-full transition-colors duration-700"
                                    :class="
                                        budgetUsedPct > 100
                                            ? 'bg-fin-loss'
                                            : budgetUsedPct > 80
                                              ? 'bg-primary'
                                              : 'bg-fin-gain'
                                    "
                                    :style="{
                                        width:
                                            Math.min(100, budgetUsedPct) + '%',
                                    }"
                                ></div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <div
                                    class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                                >
                                    <p
                                        class="text-[10px] font-semibold text-muted-foreground"
                                    >
                                        Left to spend
                                    </p>
                                    <p
                                        class="font-mono text-base font-bold"
                                        :class="
                                            budgetRemaining >= 0
                                                ? 'text-foreground'
                                                : 'text-fin-loss'
                                        "
                                    >
                                        {{ formatCurrency(budgetRemaining) }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                                >
                                    <p
                                        class="text-[10px] font-semibold text-muted-foreground"
                                    >
                                        Safe to spend / day
                                    </p>
                                    <p
                                        class="font-mono text-base font-bold text-foreground"
                                    >
                                        {{ formatCurrency(safeToSpendPerDay) }}
                                    </p>
                                    <p
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        {{ daysLeftInMonth }}
                                        day{{
                                            daysLeftInMonth === 1 ? '' : 's'
                                        }}
                                        left
                                    </p>
                                </div>
                            </div>
                        </template>

                        <template v-else>
                            <p
                                class="text-xs leading-relaxed text-muted-foreground"
                            >
                                Set a monthly limit to see what is left and how
                                much you can spend each day.
                            </p>
                            <button
                                type="button"
                                @click="showBudgetModal = true"
                                class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Set budget
                            </button>
                        </template>
                    </div>

                    <!-- Category Breakdown -->
                    <div
                        v-if="expensesByCategory?.length"
                        class="surface-card premium-hover animate-fade-up stagger-5 rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                    >
                        <button
                            @click="toggleSection('categories')"
                            class="group mb-2 flex w-full items-center justify-between"
                        >
                            <h2
                                class="font-display text-left text-xs font-bold text-foreground sm:text-sm"
                            >
                                Expense Breakdown
                            </h2>
                            <ChevronDown
                                class="h-3.5 w-3.5 shrink-0 text-muted-foreground/50 transition-transform duration-200"
                                :class="
                                    sectionStates.categories ? 'rotate-180' : ''
                                "
                            />
                        </button>
                        <div
                            v-show="!sectionStates.categories"
                            class="space-y-2.5 sm:space-y-3"
                        >
                            <div
                                v-for="(cat, idx) in expensesByCategory"
                                :key="cat.category"
                            >
                                <div
                                    class="mb-1 flex items-center justify-between"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            class="h-1.5 w-1.5 shrink-0 rounded-full sm:h-2 sm:w-2"
                                            :style="{
                                                backgroundColor:
                                                    catColors[
                                                        idx % catColors.length
                                                    ],
                                            }"
                                        ></span
                                        ><span
                                            class="font-sans text-[11px] font-semibold text-foreground sm:text-xs"
                                            >{{ cat.category }}</span
                                        >
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="text-[9px] text-muted-foreground sm:text-[10px]"
                                            >{{ cat.percentage }}%</span
                                        ><span
                                            class="font-mono text-[11px] font-bold text-foreground sm:text-xs"
                                            >{{
                                                formatCurrency(cat.amount)
                                            }}</span
                                        >
                                    </div>
                                </div>
                                <div
                                    class="h-1 w-full overflow-hidden rounded-full bg-muted/40 sm:h-1.5"
                                >
                                    <div
                                        class="animate-bar-fill h-full origin-left rounded-full"
                                        :style="{
                                            width: cat.percentage + '%',
                                            backgroundColor:
                                                catColors[
                                                    idx % catColors.length
                                                ],
                                            animationDelay: idx * 100 + 'ms',
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Financial Goals -->
                    <div
                        class="surface-card animate-fade-up stagger-5 rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                    >
                        <div
                            class="mb-2 flex w-full items-center justify-between"
                        >
                            <button
                                @click="toggleSection('goals')"
                                class="group flex items-center gap-2"
                            >
                                <h2
                                    class="font-display text-left text-xs font-bold text-foreground sm:text-sm"
                                >
                                    Financial Goals
                                </h2>
                                <ChevronDown
                                    class="h-3.5 w-3.5 shrink-0 text-muted-foreground/50 transition-transform duration-200"
                                    :class="
                                        sectionStates.goals ? 'rotate-180' : ''
                                    "
                                />
                            </button>
                            <button
                                v-if="financialGoals?.length"
                                @click="showGoalModal = true"
                                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-[9px] font-bold text-primary transition-colors hover:bg-primary/20 sm:text-[10px]"
                            >
                                <Plus class="h-3 w-3" />
                                Add goal
                            </button>
                        </div>
                        <div
                            v-show="!sectionStates.goals"
                            class="grid gap-3 sm:gap-4 md:grid-cols-2"
                        >
                            <div
                                v-for="goal in financialGoals"
                                :key="goal.id"
                                class="group relative rounded-xl border border-border/30 bg-muted/20 p-2.5 sm:p-3"
                            >
                                <button
                                    type="button"
                                    @click="deleteGoal(goal.id)"
                                    :aria-label="`Delete ${goal.name} goal`"
                                    class="absolute top-2 right-2 rounded p-1 text-muted-foreground opacity-100 transition-colors hover:bg-destructive/10 hover:text-destructive md:opacity-0 md:group-hover:opacity-100"
                                >
                                    <X class="h-3 w-3" />
                                </button>
                                <div class="flex items-center gap-2.5 sm:gap-3">
                                    <div
                                        class="relative h-10 w-10 shrink-0 sm:h-12 sm:w-12"
                                    >
                                        <svg
                                            class="h-full w-full -rotate-90"
                                            viewBox="0 0 120 120"
                                        >
                                            <circle
                                                cx="60"
                                                cy="60"
                                                r="50"
                                                fill="none"
                                                class="stroke-border/30"
                                                stroke-width="8"
                                            />
                                            <circle
                                                cx="60"
                                                cy="60"
                                                r="50"
                                                fill="none"
                                                :stroke="goal.color"
                                                stroke-width="8"
                                                stroke-linecap="round"
                                                :stroke-dasharray="
                                                    2 * Math.PI * 50
                                                "
                                                :stroke-dashoffset="
                                                    2 * Math.PI * 50 -
                                                    Math.min(
                                                        1,
                                                        goal.current_amount /
                                                            goal.target_amount,
                                                    ) *
                                                        2 *
                                                        Math.PI *
                                                        50
                                                "
                                            />
                                        </svg>
                                        <div
                                            class="absolute inset-0 flex items-center justify-center"
                                        >
                                            <span
                                                class="font-mono text-[8px] font-bold sm:text-[9px]"
                                                >{{
                                                    Math.round(
                                                        (goal.current_amount /
                                                            goal.target_amount) *
                                                            100,
                                                    )
                                                }}%</span
                                            >
                                        </div>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="truncate text-[11px] font-bold text-foreground sm:text-xs"
                                        >
                                            {{ goal.name }}
                                        </p>
                                        <p
                                            class="font-mono text-[9px] text-muted-foreground sm:text-[10px]"
                                        >
                                            {{
                                                formatCurrency(
                                                    goal.current_amount,
                                                )
                                            }}
                                            /
                                            {{
                                                formatCurrency(
                                                    goal.target_amount,
                                                )
                                            }}
                                        </p>
                                        <p
                                            v-if="goal.deadline"
                                            class="mt-0.5 text-[8px] text-muted-foreground sm:text-[9px]"
                                        >
                                            Due
                                            {{ formatDateOnly(goal.deadline) }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button
                            v-if="!financialGoals?.length"
                            type="button"
                            @click="showGoalModal = true"
                            class="flex w-full flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-border/60 px-4 py-6 text-center transition-colors hover:border-primary/40 hover:bg-primary/5"
                        >
                            <span
                                class="mb-1 flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 text-primary"
                            >
                                <Target class="h-4 w-4" />
                            </span>
                            <span class="text-[11px] font-bold text-foreground"
                                >No goals yet</span
                            >
                            <span class="text-[10px] text-muted-foreground"
                                >Set a target and watch your progress.</span
                            >
                        </button>
                    </div>

                    <!-- Recent Activity Timeline -->
                    <div
                        v-if="recentActivity?.length"
                        class="surface-card premium-hover animate-fade-up stagger-5 rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                    >
                        <div
                            class="mb-2 flex w-full items-center justify-between"
                        >
                            <button
                                @click="toggleSection('activity')"
                                class="group flex items-center gap-1.5"
                            >
                                <Activity
                                    class="h-3 w-3 text-primary sm:h-3.5 sm:w-3.5"
                                />
                                <h2
                                    class="font-display text-xs font-bold text-foreground sm:text-sm"
                                >
                                    Recent Activity
                                </h2>
                                <ChevronDown
                                    class="h-3.5 w-3.5 shrink-0 text-muted-foreground/50 transition-transform duration-200"
                                    :class="
                                        sectionStates.activity
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                            <Link
                                href="/history"
                                class="text-[10px] font-semibold text-primary hover:underline"
                                >View all</Link
                            >
                        </div>
                        <div
                            v-show="!sectionStates.activity"
                            class="space-y-0 divide-y divide-border/20"
                        >
                            <div
                                v-for="item in recentActivity"
                                :key="`${item.type}-${item.id}`"
                                class="flex items-center justify-between py-2 first:pt-0 last:pb-0 sm:py-2.5"
                            >
                                <div class="flex items-center gap-2 sm:gap-2.5">
                                    <div
                                        :class="[
                                            'h-1.5 w-1.5 shrink-0 rounded-full',
                                            item.type === 'income'
                                                ? 'bg-fin-gain'
                                                : 'bg-fin-loss',
                                        ]"
                                    ></div>
                                    <div>
                                        <p
                                            class="text-[11px] font-semibold text-foreground sm:text-xs"
                                        >
                                            {{
                                                item.category ||
                                                (item.type === 'income'
                                                    ? 'Income'
                                                    : 'Expense')
                                            }}
                                        </p>
                                        <p
                                            class="text-[9px] text-muted-foreground sm:text-[10px]"
                                        >
                                            {{ item.date }}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'font-mono text-[11px] font-bold sm:text-xs',
                                        item.type === 'income'
                                            ? 'text-fin-gain'
                                            : 'text-fin-loss',
                                    ]"
                                    >{{ item.type === 'income' ? '+' : '-'
                                    }}{{ formatCurrency(item.amount) }}</span
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Income & Expense Entry Lists -->
                    <div
                        class="animate-fade-up stagger-5 grid grid-cols-2 gap-3 sm:gap-4"
                    >
                        <div
                            class="surface-card premium-hover rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                        >
                            <div
                                class="mb-2 flex items-center gap-1.5 sm:mb-3 sm:gap-2"
                            >
                                <div class="rounded bg-fin-gain/10 p-1">
                                    <Wallet
                                        class="h-3 w-3 text-fin-gain sm:h-3.5 sm:w-3.5"
                                    />
                                </div>
                                <h2
                                    class="text-[11px] font-bold text-foreground sm:text-sm"
                                >
                                    Income
                                </h2>
                                <span
                                    class="ml-auto text-[8px] text-muted-foreground sm:text-[10px]"
                                    >{{ fmtYearMonth(currentMonth) }}</span
                                >
                            </div>
                            <div
                                v-if="incomeEntries.length"
                                class="divide-y divide-border/20"
                            >
                                <TransitionGroup name="list-slide" appear>
                                    <div
                                        v-for="e in incomeEntries"
                                        :key="e.id"
                                        class="entry-row group flex items-start justify-between py-2 first:pt-0 sm:py-2.5"
                                    >
                                        <div>
                                            <p
                                                class="font-mono text-[11px] font-semibold text-fin-gain sm:text-xs"
                                            >
                                                +{{ formatCurrency(e.amount) }}
                                            </p>
                                            <div
                                                class="mt-0.5 flex gap-1 sm:mt-1 sm:gap-1.5"
                                            >
                                                <span
                                                    class="text-[9px] text-muted-foreground sm:text-[10px]"
                                                    >{{ e.date }}</span
                                                ><span
                                                    v-if="e.category"
                                                    class="rounded-full bg-muted/50 px-1 py-0.5 text-[8px] font-semibold text-muted-foreground sm:px-1.5 sm:text-[9px]"
                                                    >{{ e.category }}</span
                                                >
                                            </div>
                                        </div>
                                        <button
                                            @click="deleteEntry(e.id, 'income')"
                                            class="p-1 text-muted-foreground opacity-100 transition-colors hover:text-destructive md:opacity-0 md:group-hover:opacity-100"
                                        >
                                            <span class="text-[10px] sm:text-xs"
                                                >✕</span
                                            >
                                        </button>
                                    </div>
                                </TransitionGroup>
                            </div>
                            <div v-else class="py-4 text-center sm:py-6">
                                <Wallet
                                    class="mx-auto mb-1 h-5 w-5 text-muted-foreground/20 sm:h-6 sm:w-6"
                                />
                                <p
                                    class="text-[9px] text-muted-foreground sm:text-[10px]"
                                >
                                    No income
                                </p>
                            </div>
                        </div>
                        <div
                            class="surface-card premium-hover rounded-2xl p-3.5 sm:rounded-[20px] sm:p-4"
                        >
                            <div
                                class="mb-2 flex items-center gap-1.5 sm:mb-3 sm:gap-2"
                            >
                                <div class="rounded bg-fin-loss/10 p-1">
                                    <TrendingDown
                                        class="h-3 w-3 text-fin-loss sm:h-3.5 sm:w-3.5"
                                    />
                                </div>
                                <h2
                                    class="text-[11px] font-bold text-foreground sm:text-sm"
                                >
                                    Expenses
                                </h2>
                                <span
                                    class="ml-auto text-[8px] text-muted-foreground sm:text-[10px]"
                                    >{{ fmtYearMonth(currentMonth) }}</span
                                >
                            </div>
                            <div
                                v-if="expenseEntries.length"
                                class="divide-y divide-border/20"
                            >
                                <TransitionGroup name="list-slide" appear>
                                    <div
                                        v-for="e in expenseEntries"
                                        :key="e.id"
                                        class="entry-row group flex items-start justify-between py-2 first:pt-0 sm:py-2.5"
                                    >
                                        <div>
                                            <p
                                                class="font-mono text-[11px] font-semibold text-fin-loss sm:text-xs"
                                            >
                                                -{{ formatCurrency(e.amount) }}
                                            </p>
                                            <div
                                                class="mt-0.5 flex gap-1 sm:mt-1 sm:gap-1.5"
                                            >
                                                <span
                                                    class="text-[9px] text-muted-foreground sm:text-[10px]"
                                                    >{{ e.date }}</span
                                                ><span
                                                    v-if="e.category"
                                                    class="rounded-full bg-muted/50 px-1 py-0.5 text-[8px] font-semibold text-muted-foreground sm:px-1.5 sm:text-[9px]"
                                                    >{{ e.category }}</span
                                                >
                                            </div>
                                        </div>
                                        <button
                                            @click="
                                                deleteEntry(e.id, 'expense')
                                            "
                                            class="p-1 text-muted-foreground opacity-100 transition-colors hover:text-destructive md:opacity-0 md:group-hover:opacity-100"
                                        >
                                            <span class="text-[10px] sm:text-xs"
                                                >✕</span
                                            >
                                        </button>
                                    </div>
                                </TransitionGroup>
                            </div>
                            <div v-else class="py-4 text-center sm:py-6">
                                <TrendingDown
                                    class="mx-auto mb-1 h-5 w-5 text-muted-foreground/20 sm:h-6 sm:w-6"
                                />
                                <p
                                    class="text-[9px] text-muted-foreground sm:text-[10px]"
                                >
                                    No expenses
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </PullToRefresh>
        </template>
    </AppLayout>

    <!-- Welcome Modal -->
    <Dialog v-model:open="showWelcomeModal">
        <DialogContent
            class="max-w-[95vw] overflow-hidden border-none bg-transparent p-0 shadow-none sm:max-w-110"
        >
            <div
                class="relative animate-in overflow-hidden rounded-4xl border border-border/50 bg-card shadow-2xl duration-300 zoom-in-95"
            >
                <!-- Background Glow -->

                <div
                    class="relative flex flex-col items-center p-6 text-center sm:p-8"
                >
                    <!-- Mascot Image -->
                    <div class="group relative mb-4 sm:mb-6">
                        <div
                            class="relative h-24 w-24 overflow-hidden rounded-full border-4 border-card bg-muted/30 shadow-xl sm:h-32 sm:w-32"
                        >
                            <img
                                src="/images/welcome_mascot.png"
                                alt="Mascot"
                                class="h-full w-full object-cover"
                            />
                        </div>
                        <div
                            class="absolute -right-1 -bottom-1 rounded-2xl bg-primary p-1.5 text-primary-foreground shadow-lg sm:-right-2 sm:-bottom-2 sm:p-2"
                        >
                            <Zap class="h-3 w-3 sm:h-4 sm:w-4" />
                        </div>
                    </div>

                    <DialogHeader class="space-y-2 sm:space-y-3">
                        <DialogTitle
                            class="font-display text-2xl font-semibold sm:text-3xl"
                        >
                            Welcome Back,
                            <span class="text-primary">{{
                                user.name.split(' ')[0]
                            }}</span
                            >!
                        </DialogTitle>
                        <DialogDescription
                            class="px-2 text-sm leading-relaxed font-medium text-muted-foreground sm:px-4 sm:text-base"
                        >
                            We're excited to have you back! Your personal
                            finance hub is ready. Let's make some smart moves
                            today.
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="mt-6 grid w-full grid-cols-2 gap-2 sm:mt-8 sm:gap-3"
                    >
                        <div
                            class="rounded-2xl border border-border/40 bg-muted/30 p-3 text-left sm:p-4"
                        >
                            <p
                                class="mb-1 text-[9px] font-bold text-muted-foreground sm:text-[10px]"
                            >
                                Total Balance
                            </p>
                            <p
                                class="font-mono text-base font-bold text-foreground sm:text-lg"
                            >
                                {{
                                    formatCurrency(props.dashboard.totalBalance)
                                }}
                            </p>
                        </div>
                        <div
                            class="rounded-2xl border border-border/40 bg-muted/30 p-3 text-left sm:p-4"
                        >
                            <p
                                class="mb-1 text-[9px] font-bold text-muted-foreground sm:text-[10px]"
                            >
                                Health Score
                            </p>
                            <p
                                class="font-mono text-base font-bold sm:text-lg"
                                :style="{ color: healthColor }"
                            >
                                {{ healthScore }}
                            </p>
                        </div>
                    </div>

                    <DialogFooter class="mt-6 w-full sm:mt-8 sm:justify-center">
                        <button
                            @click="startOnboardingFromWelcome"
                            class="w-full rounded-2xl bg-primary px-8 py-3 text-sm font-bold text-primary-foreground shadow-lg transition-colors active:scale-[0.98] sm:w-auto sm:rounded-[20px] sm:px-10 sm:py-4 sm:text-base"
                        >
                            Get Started
                        </button>
                    </DialogFooter>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <TransactionModal
        v-model:open="showIncomeModal"
        type="income"
        title="Add Income"
        :accounts="accounts"
        @submit="addIncome"
    />

    <TransactionModal
        v-model:open="showExpenseModal"
        type="expense"
        title="Add Expense"
        :accounts="accounts"
        @submit="addExpense"
    />

    <!-- Budget Modal -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showBudgetModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm"
                @click.self="showBudgetModal = false"
            >
                <Transition
                    appear
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="opacity-0 scale-95 translate-y-2"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                >
                    <div
                        ref="budgetModalRef"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="budget-modal-title"
                        tabindex="-1"
                        class="surface-elevated mx-4 max-h-[90vh] w-full max-w-sm overflow-y-auto rounded-2xl p-4"
                    >
                        <div class="mb-3 flex items-center gap-2">
                            <div class="rounded-lg bg-primary/10 p-1.5">
                                <Target class="h-4 w-4 text-primary" />
                            </div>
                            <h3
                                id="budget-modal-title"
                                class="text-lg font-bold"
                            >
                                Set Monthly Budget
                            </h3>
                        </div>
                        <div>
                            <label
                                class="block text-sm font-semibold text-muted-foreground"
                                >Monthly Spending Limit</label
                            ><input
                                v-model="budgetForm.monthly_limit"
                                type="number"
                                placeholder="0.00"
                                class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-1.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 focus:outline-none sm:py-2"
                            />
                        </div>
                        <div class="mt-3 flex gap-2 sm:mt-5">
                            <button
                                @click="showBudgetModal = false"
                                class="flex-1 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-muted-foreground hover:bg-accent/50"
                            >
                                Cancel</button
                            ><button
                                @click="saveBudget"
                                class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                Save
                            </button>
                        </div>
                    </div></Transition
                >
            </div></Transition
        >
    </Teleport>

    <!-- Goal Modal -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showGoalModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm"
                @click.self="showGoalModal = false"
            >
                <Transition
                    appear
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="opacity-0 scale-95 translate-y-2"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                >
                    <div
                        ref="goalModalRef"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="goal-modal-title"
                        tabindex="-1"
                        class="surface-elevated mx-4 max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl p-4"
                    >
                        <div class="mb-3 flex items-center gap-2">
                            <div class="rounded-lg bg-primary/10 p-1.5">
                                <Zap class="h-4 w-4 text-primary" />
                            </div>
                            <h3 id="goal-modal-title" class="text-lg font-bold">
                                Add Financial Goal
                            </h3>
                        </div>
                        <div class="space-y-2 sm:space-y-4">
                            <div>
                                <label
                                    class="block text-sm font-semibold text-muted-foreground"
                                    >Goal Name</label
                                ><input
                                    v-model="goalForm.name"
                                    type="text"
                                    placeholder="e.g., Emergency Fund"
                                    class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-1.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 focus:outline-none sm:py-2"
                                />
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label
                                        class="block text-sm font-semibold text-muted-foreground"
                                        >Target</label
                                    ><input
                                        v-model="goalForm.target_amount"
                                        type="number"
                                        placeholder="50000"
                                        class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-1.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 focus:outline-none sm:py-2"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-semibold text-muted-foreground"
                                        >Saved So Far</label
                                    ><input
                                        v-model="goalForm.current_amount"
                                        type="number"
                                        placeholder="0"
                                        class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-1.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 focus:outline-none sm:py-2"
                                    />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label
                                        class="block text-sm font-semibold text-muted-foreground"
                                        >Deadline</label
                                    ><input
                                        v-model="goalForm.deadline"
                                        type="date"
                                        class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-1.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 focus:outline-none sm:py-2"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-semibold text-muted-foreground"
                                        >Color</label
                                    ><input
                                        v-model="goalForm.color"
                                        type="color"
                                        class="mt-1 h-9 w-full cursor-pointer rounded-lg border border-border bg-card sm:h-10"
                                    />
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 flex gap-2 sm:mt-5">
                            <button
                                @click="showGoalModal = false"
                                class="flex-1 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-muted-foreground hover:bg-accent/50"
                            >
                                Cancel</button
                            ><button
                                @click="addGoal"
                                class="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                Add
                            </button>
                        </div>
                    </div></Transition
                >
            </div></Transition
        >
    </Teleport>

    <RecurringEntryModal
        v-model:open="showRecurringModal"
        title="Add Recurring"
        @submit="addRecurring"
    />

    <MonthPickerSheet v-model:open="showMonthPicker" v-model="selectedDate" />
</template>
