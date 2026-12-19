<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowDownRight,
    ArrowUpRight,
    CalendarClock,
    CalendarDays,
    CalendarRange,
    CreditCard,
    Download,
    Grid3x3,
    History,
    Landmark,
    LayoutGrid,
    LineChart,
    PiggyBank,
    Plus,
    ReceiptText,
    Settings,
    Tags,
    Wallet,
} from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';
import { ref } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard, analytics } from '@/routes';

type BottomNavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    match?: string[];
};

const { isCurrentUrl } = useCurrentUrl();

const primaryNavItems: BottomNavItem[] = [
    {
        title: 'Overview',
        href: dashboard().url,
        icon: LayoutGrid,
        match: ['/history', '/calendar'],
    },
    {
        title: 'Transactions',
        href: '/expenses',
        icon: ReceiptText,
        match: ['/incomes'],
    },
];

const walletsItem: BottomNavItem = {
    title: 'Wallets',
    href: '/wallets',
    icon: CreditCard,
};

const moreGroups: { title: string; items: BottomNavItem[] }[] = [
    {
        title: 'Overview',
        items: [
            { title: 'History', href: '/history', icon: History },
            { title: 'Calendar', href: '/calendar', icon: CalendarDays },
        ],
    },
    {
        title: 'Transactions',
        items: [
            { title: 'Expenses', href: '/expenses', icon: ReceiptText },
            { title: 'Income', href: '/incomes', icon: Wallet },
        ],
    },
    {
        title: 'Bills',
        items: [
            { title: 'Bills', href: '/bills', icon: CalendarClock },
            { title: 'Envelopes', href: '/envelopes', icon: PiggyBank },
        ],
    },
    {
        title: 'Insights',
        items: [
            { title: 'Analytics', href: analytics().url, icon: LineChart },
            { title: 'Yearly', href: '/yearly', icon: CalendarRange },
            { title: 'Assets', href: '/assets', icon: Landmark },
        ],
    },
    {
        title: 'Account',
        items: [
            { title: 'Categories', href: '/categories', icon: Tags },
            { title: 'Import', href: '/import', icon: Download },
            { title: 'Settings', href: '/settings/profile', icon: Settings },
        ],
    },
];

const bottomNavItems = [...primaryNavItems, walletsItem];

const moreItems = moreGroups
    .flatMap((group) => group.items)
    .filter(
        (item) =>
            !bottomNavItems.some(
                (nav) =>
                    item.href === nav.href ||
                    (nav.match ?? []).includes(item.href),
            ),
    );

const itemActive = (item: BottomNavItem) =>
    isCurrentUrl(item.href) ||
    (item.match ?? []).some((path) => isCurrentUrl(path));

const isMoreActive = () => moreItems.some((item) => isCurrentUrl(item.href));

const showAddSheet = ref(false);
const showMoreSheet = ref(false);

const quickAddOptions = [
    {
        key: 'wallets-add-modal',
        href: '/wallets',
        label: 'Wallet',
        sub: 'Account or card',
        icon: Wallet,
        accent: 'indigo',
    },
    {
        key: 'expenses-add-modal',
        href: '/expenses',
        label: 'Expense',
        sub: 'One-time spend',
        icon: ArrowUpRight,
        accent: 'amber',
    },
    {
        key: 'bills-add-modal',
        href: '/bills',
        label: 'Bill',
        sub: 'Recurring expense',
        icon: CalendarClock,
        accent: 'rose',
    },
    {
        key: 'incomes-add-modal',
        href: '/incomes',
        label: 'Income',
        sub: 'Recurring earning',
        icon: ArrowDownRight,
        accent: 'emerald',
    },
];

const accentClasses: Record<
    string,
    {
        bg: string;
        bgHover: string;
        iconBg: string;
        iconText: string;
        border: string;
    }
> = {
    indigo: {
        bg: 'bg-primary/10',
        bgHover: 'hover:bg-primary/15',
        iconBg: 'bg-primary/20',
        iconText: 'text-primary',
        border: 'hover:border-primary/40',
    },
    rose: {
        bg: 'bg-destructive/10',
        bgHover: 'hover:bg-destructive/15',
        iconBg: 'bg-destructive/20',
        iconText: 'text-destructive',
        border: 'hover:border-destructive/40',
    },
    emerald: {
        bg: 'bg-primary/10',
        bgHover: 'hover:bg-primary/15',
        iconBg: 'bg-primary/20',
        iconText: 'text-primary',
        border: 'hover:border-primary/40',
    },
    amber: {
        bg: 'bg-primary/10',
        bgHover: 'hover:bg-primary/15',
        iconBg: 'bg-primary/20',
        iconText: 'text-primary',
        border: 'hover:border-primary/40',
    },
};

const triggerAdd = (option: (typeof quickAddOptions)[number]) => {
    showAddSheet.value = false;
    try {
        localStorage.setItem(option.key, 'true');
    } catch {}
    router.visit(option.href);
};
</script>

<template>
    <nav
        aria-label="Main"
        class="fixed right-4 left-4 z-50 rounded-[2.5rem] border border-border/40 bg-background/70 shadow-lg backdrop-blur-md sm:right-6 sm:left-6 md:hidden"
        style="bottom: calc(1.5rem + env(safe-area-inset-bottom))"
    >
        <div class="flex items-center justify-around px-2 pt-2 pb-2">
            <Link
                v-for="item in primaryNavItems"
                :key="item.title"
                :href="item.href"
                :aria-current="itemActive(item) ? 'page' : undefined"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1 text-[10px] font-semibold transition-colors"
                :class="
                    itemActive(item)
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <span
                    class="flex h-8 w-12 items-center justify-center rounded-2xl transition-colors"
                    :class="itemActive(item) ? 'bg-primary/10' : ''"
                >
                    <component :is="item.icon" class="h-5 w-5" />
                </span>
                <span class="truncate">{{ item.title }}</span>
            </Link>

            <button
                type="button"
                @click="showAddSheet = true"
                class="relative mx-1 -mt-6 flex flex-col items-center justify-center"
                aria-label="Quick add"
            >
                <span
                    class="flex h-14 w-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xl ring-4 ring-background transition-transform active:scale-90"
                >
                    <Plus class="h-6 w-6" />
                </span>
                <span class="mt-1 text-[10px] font-bold text-foreground"
                    >Add</span
                >
            </button>

            <Link
                :href="walletsItem.href"
                :aria-current="itemActive(walletsItem) ? 'page' : undefined"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1 text-[10px] font-semibold transition-colors"
                :class="
                    itemActive(walletsItem)
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <span
                    class="flex h-8 w-12 items-center justify-center rounded-2xl transition-colors"
                    :class="itemActive(walletsItem) ? 'bg-primary/10' : ''"
                >
                    <component :is="walletsItem.icon" class="h-5 w-5" />
                </span>
                <span class="truncate">{{ walletsItem.title }}</span>
            </Link>

            <button
                type="button"
                @click="showMoreSheet = true"
                :aria-expanded="showMoreSheet"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1 text-[10px] font-semibold transition-colors"
                :class="
                    isMoreActive()
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <span
                    class="flex h-8 w-12 items-center justify-center rounded-2xl transition-colors"
                    :class="isMoreActive() ? 'bg-primary/10' : ''"
                >
                    <Grid3x3 class="h-5 w-5" />
                </span>
                <span class="truncate">More</span>
            </button>
        </div>
    </nav>

    <!-- ===== Quick Add Sheet ===== -->
    <Sheet :open="showAddSheet" @update:open="showAddSheet = $event">
        <SheetContent
            side="bottom"
            class="rounded-t-3xl border-border/50 p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] md:hidden"
        >
            <SheetHeader class="p-0 text-left">
                <SheetTitle class="text-sm font-semibold">Quick Add</SheetTitle>
            </SheetHeader>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="opt in quickAddOptions"
                    :key="opt.key"
                    type="button"
                    @click="triggerAdd(opt)"
                    :class="[
                        'flex flex-col items-center justify-center gap-2 rounded-2xl border border-border/40 p-3 transition-colors active:scale-95',
                        accentClasses[opt.accent].bg,
                        accentClasses[opt.accent].bgHover,
                        accentClasses[opt.accent].border,
                    ]"
                >
                    <span
                        :class="[
                            'rounded-xl p-2',
                            accentClasses[opt.accent].iconBg,
                            accentClasses[opt.accent].iconText,
                        ]"
                    >
                        <component :is="opt.icon" class="h-5 w-5" />
                    </span>
                    <span class="text-xs font-semibold">{{ opt.label }}</span>
                    <span
                        class="text-center text-[9px] leading-tight text-muted-foreground"
                        >{{ opt.sub }}</span
                    >
                </button>
            </div>
        </SheetContent>
    </Sheet>

    <!-- ===== More Navigation Sheet ===== -->
    <Sheet :open="showMoreSheet" @update:open="showMoreSheet = $event">
        <SheetContent
            side="bottom"
            class="rounded-t-3xl border-border/50 p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] md:hidden"
        >
            <SheetHeader class="p-0 pr-8 text-left">
                <SheetTitle class="text-sm font-semibold">All Pages</SheetTitle>
            </SheetHeader>
            <div
                class="max-h-[65vh] space-y-4 overflow-y-auto p-0.5 [scrollbar-width:thin]"
            >
                <div v-for="group in moreGroups" :key="group.title">
                    <p
                        class="mb-1.5 px-1 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ group.title }}
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <Link
                            v-for="item in group.items"
                            :key="item.title"
                            :href="item.href"
                            :aria-current="
                                isCurrentUrl(item.href) ? 'page' : undefined
                            "
                            @click="showMoreSheet = false"
                            class="flex items-center gap-2.5 rounded-2xl border px-3 py-2.5 text-xs font-semibold transition-colors active:scale-[0.98]"
                            :class="
                                isCurrentUrl(item.href)
                                    ? 'border-primary/40 bg-primary/10 text-primary'
                                    : 'border-border/40 bg-card/40 text-foreground hover:border-border/70 hover:bg-card'
                            "
                        >
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl"
                                :class="
                                    isCurrentUrl(item.href)
                                        ? 'bg-primary/15 text-primary'
                                        : 'bg-muted/50 text-muted-foreground'
                                "
                            >
                                <component :is="item.icon" class="h-4 w-4" />
                            </span>
                            <span class="truncate">{{ item.title }}</span>
                        </Link>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
