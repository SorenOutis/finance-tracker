<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Banknote,
    CalendarClock,
    CalendarDays,
    CalendarRange,
    CreditCard,
    History,
    Landmark,
    LayoutGrid,
    Lightbulb,
    LineChart,
    PiggyBank,
    ReceiptText,
    Settings,
    SlidersHorizontal,
    Sparkles,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard, analytics } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Overview',
        href: dashboard(),
        icon: LayoutGrid,
        children: [
            { title: 'Payday', href: '/payday', icon: Banknote },
            { title: 'History', href: '/history', icon: History },
            { title: 'Calendar', href: '/calendar', icon: CalendarDays },
        ],
    },
    {
        title: 'Copilot',
        href: '/copilot',
        icon: Sparkles,
    },
    {
        title: 'Wallets',
        href: '/wallets',
        icon: CreditCard,
    },
    {
        title: 'Transactions',
        href: '/expenses',
        icon: ReceiptText,
        children: [
            { title: 'Expenses', href: '/expenses', icon: ReceiptText },
            { title: 'Income', href: '/incomes', icon: Wallet },
        ],
    },
    {
        title: 'Bills',
        href: '/bills',
        icon: CalendarClock,
        children: [
            { title: 'Bills', href: '/bills', icon: CalendarClock },
            { title: 'Envelopes', href: '/envelopes', icon: PiggyBank },
        ],
    },
    {
        title: 'Insights',
        href: analytics(),
        icon: LineChart,
        children: [
            { title: 'Analytics', href: analytics(), icon: LineChart },
            { title: 'AI Insights', href: '/insights', icon: Lightbulb },
            { title: 'Forecast', href: '/forecast', icon: TrendingUp },
            { title: 'Simulator', href: '/simulator', icon: SlidersHorizontal },
            { title: 'Yearly', href: '/yearly', icon: CalendarRange },
            { title: 'Assets', href: '/assets', icon: Landmark },
        ],
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
const isSettingsActive = () =>
    ['/settings', '/categories', '/import'].some((path) =>
        isCurrentOrParentUrl(path),
    );
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        :is-active="isSettingsActive()"
                        tooltip="Settings"
                        class="h-9 rounded-lg px-2.5 data-[active=true]:bg-primary/10 data-[active=true]:font-semibold data-[active=true]:text-primary"
                    >
                        <Link :href="editProfile()">
                            <Settings />
                            <span>Settings</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
