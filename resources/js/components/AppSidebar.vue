<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    CreditCard,
    LayoutGrid,
    LineChart,
    ReceiptText,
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
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard, analytics } from '@/routes';
import type { NavItem } from '@/types';

const mainNavGroups: NavGroup[] = [
    {
        title: '',
        items: [
            {
                title: 'Overview',
                href: dashboard(),
                icon: LayoutGrid,
                match: ['/history', '/calendar'],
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
                match: ['/incomes'],
            },
            {
                title: 'Bills',
                href: '/bills',
                icon: CalendarClock,
                match: ['/envelopes'],
            },
            {
                title: 'Insights',
                href: analytics(),
                icon: LineChart,
                match: ['/yearly', '/assets'],
            },
        ],
    },
];

const footerNavItems: NavItem[] = [];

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
            <NavMain :groups="mainNavGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        :is-active="isSettingsActive()"
                        tooltip="Settings"
                    >
                        <Link href="/settings/profile">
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
