import {
    CalendarClock,
    CalendarDays,
    CalendarRange,
    History,
    Landmark,
    LayoutGrid,
    Lightbulb,
    LineChart,
    PiggyBank,
    ReceiptText,
    SlidersHorizontal,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';

export type SectionTab = {
    title: string;
    href: string;
    icon?: LucideIcon;
};

export const overviewTabs: SectionTab[] = [
    { title: 'Overview', href: '/dashboard', icon: LayoutGrid },
    { title: 'History', href: '/history', icon: History },
    { title: 'Calendar', href: '/calendar', icon: CalendarDays },
];

export const transactionTabs: SectionTab[] = [
    { title: 'Expenses', href: '/expenses', icon: ReceiptText },
    { title: 'Income', href: '/incomes', icon: Wallet },
];

export const billsTabs: SectionTab[] = [
    { title: 'Bills', href: '/bills', icon: CalendarClock },
    { title: 'Envelopes', href: '/envelopes', icon: PiggyBank },
];

export const insightTabs: SectionTab[] = [
    { title: 'Analytics', href: '/analytics', icon: LineChart },
    { title: 'AI Insights', href: '/insights', icon: Lightbulb },
    { title: 'Forecast', href: '/forecast', icon: TrendingUp },
    { title: 'Simulator', href: '/simulator', icon: SlidersHorizontal },
    { title: 'Yearly', href: '/yearly', icon: CalendarRange },
    { title: 'Assets', href: '/assets', icon: Landmark },
];
