<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    LayoutGrid,
    LineChart,
    CalendarClock,
    CreditCard,
    Wallet,
    History,
    ReceiptText,
    Tags,
    CalendarDays,
    Download,
    PiggyBank,
    Sparkles,
    Landmark,
    CalendarRange,
    Settings,
} from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import type { NavGroup } from '@/components/NavMain.vue';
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
import { dashboard, analytics } from '@/routes';
import type { NavItem } from '@/types';

const mainNavGroups: NavGroup[] = [
    {
        title: 'Overview',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: 'History',
                href: '/history',
                icon: History,
            },
            {
                title: 'Calendar',
                href: '/calendar',
                icon: CalendarDays,
            },
        ],
    },
    {
        title: 'Money',
        items: [
            {
                title: 'Wallets',
                href: '/wallets',
                icon: CreditCard,
            },
            {
                title: 'Expenses',
                href: '/expenses',
                icon: ReceiptText,
            },
            {
                title: 'Income',
                href: '/incomes',
                icon: Wallet,
            },
            {
                title: 'Bills',
                href: '/bills',
                icon: CalendarClock,
            },
            {
                title: 'Envelopes',
                href: '/envelopes',
                icon: PiggyBank,
            },
        ],
    },
    {
        title: 'Insights',
        items: [
            {
                title: 'Analytics',
                href: analytics(),
                icon: LineChart,
            },
            {
                title: 'Yearly',
                href: '/yearly',
                icon: CalendarRange,
            },
            {
                title: 'Assets',
                href: '/assets',
                icon: Landmark,
            },
        ],
    },
    {
        title: 'Tools',
        items: [
            {
                title: 'Categories',
                href: '/categories',
                icon: Tags,
            },
            {
                title: 'Import',
                href: '/import',
                icon: Download,
            },
        ],
    },
    {
        title: 'Account',
        items: [
            {
                title: 'Pricing',
                href: '/pricing',
                icon: Sparkles,
            },
            {
                title: 'Settings',
                href: '/settings/profile',
                icon: Settings,
            },
        ],
    },
];

const footerNavItems: NavItem[] = [];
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
            <NavMain :groups="mainNavGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
