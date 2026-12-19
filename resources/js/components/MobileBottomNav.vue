<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    LayoutGrid,
    History,
    CreditCard,
    Plus,
    Wallet,
    CalendarClock,
    ArrowDownRight,
    ArrowUpRight,
    X,
    LineChart,
    Tags,
    CalendarDays,
    PiggyBank,
    Download,
    Sparkles,
    ReceiptText,
    Grid3x3,
    Landmark,
    CalendarRange,
    Settings,
} from 'lucide-vue-next';
import { ref } from 'vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard, analytics } from '@/routes';

const { isCurrentUrl } = useCurrentUrl();

const navItems: { title: string; href: string; icon: typeof LayoutGrid; match?: string[] }[] = [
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
    { title: 'Wallets', href: '/wallets', icon: CreditCard },
    { title: 'More', href: '', icon: Grid3x3 },
];

const moreGroups = [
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
            { title: 'Pricing', href: '/pricing', icon: Sparkles },
            { title: 'Settings', href: '/settings/profile', icon: Settings },
        ],
    },
];

const moreItems = moreGroups.flatMap((group) => group.items);

const itemActive = (item: { href: string; match?: string[] }) =>
    isCurrentUrl(item.href) ||
    (item.match ?? []).some((path) => isCurrentUrl(path));

const topLevelPaths = ['/dashboard', '/expenses', '/incomes', '/wallets'];

function isMoreActive() {
    return moreItems.some(
        (item) =>
            item.href &&
            !topLevelPaths.includes(item.href) &&
            isCurrentUrl(item.href),
    );
}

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

const navigateTo = (href: string) => {
    showMoreSheet.value = false;
    router.visit(href);
};
</script>

<template>
    <nav
        class="fixed right-4 left-4 z-50 rounded-[2.5rem] border border-border/40 bg-background/70 shadow-lg sm:right-6 sm:left-6 md:hidden"
        style="bottom: calc(1.5rem + env(safe-area-inset-bottom))"
    >
        <div class="flex items-center justify-around px-2 pt-2 pb-2">
            <Link
                v-for="item in navItems.slice(0, 2)"
                :key="item.title"
                :href="item.href"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-medium transition-colors"
                :class="
                    itemActive(item)
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <div
                    v-show="itemActive(item)"
                    class="absolute -top-2 left-1/2 h-1 w-1 -translate-x-1/2 rounded-full bg-primary"
                />
                <component :is="item.icon" class="h-6 w-6 stroke-[1.5]" />
                <span class="truncate">{{ item.title }}</span>
            </Link>

            <button
                @click="showAddSheet = true"
                class="relative mx-1 -mt-6 flex flex-col items-center justify-center"
                aria-label="Quick add"
            >
                <div
                    class="flex h-14 w-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xl ring-4 ring-background transition-transform active:scale-90"
                >
                    <Plus class="h-6 w-6" />
                </div>
                <span class="mt-1 text-[10px] font-bold text-foreground"
                    >Add</span
                >
            </button>

            <!-- Wallet + More -->
            <Link
                :href="navItems[2].href"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-medium transition-colors"
                :class="
                    itemActive(navItems[2])
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <div
                    v-show="itemActive(navItems[2])"
                    class="absolute -top-2 left-1/2 h-1 w-1 -translate-x-1/2 rounded-full bg-primary"
                />
                <component
                    :is="navItems[2].icon"
                    class="h-6 w-6 stroke-[1.5]"
                />
                <span class="truncate">{{ navItems[2].title }}</span>
            </Link>

            <button
                @click="showMoreSheet = true"
                class="relative flex flex-1 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-medium transition-colors"
                :class="
                    isMoreActive()
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
            >
                <div
                    v-show="isMoreActive()"
                    class="absolute -top-2 left-1/2 h-1 w-1 -translate-x-1/2 rounded-full bg-primary"
                />
                <Grid3x3 class="h-6 w-6 stroke-[1.5]" />
                <span class="truncate">More</span>
            </button>
        </div>
    </nav>

    <!-- ===== Quick Add Sheet ===== -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200"
            leave-active-class="transition duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showAddSheet"
                @click="showAddSheet = false"
                class="fixed inset-0 z-[60] bg-black/50 backdrop-blur-sm md:hidden"
            />
        </Transition>
        <Transition
            enter-active-class="transition duration-300 ease-out"
            leave-active-class="transition duration-200 ease-in"
            enter-from-class="translate-y-full opacity-0"
            leave-to-class="translate-y-full opacity-0"
        >
            <div
                v-if="showAddSheet"
                class="fixed right-4 left-4 z-[61] rounded-[28px] border border-border/40 bg-background p-5 shadow-2xl md:hidden"
                style="bottom: calc(7rem + env(safe-area-inset-bottom))"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold">Quick Add</h3>
                    <button
                        @click="showAddSheet = false"
                        class="rounded-full p-1.5 hover:bg-muted/50"
                    >
                        <X class="h-4 w-4 text-muted-foreground" />
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="opt in quickAddOptions"
                        :key="opt.key"
                        @click="triggerAdd(opt)"
                        :class="[
                            'flex flex-col items-center justify-center gap-2 rounded-2xl border border-border/40 p-3 transition-colors active:scale-95',
                            accentClasses[opt.accent].bg,
                            accentClasses[opt.accent].bgHover,
                            accentClasses[opt.accent].border,
                        ]"
                    >
                        <div
                            :class="[
                                'rounded-xl p-2',
                                accentClasses[opt.accent].iconBg,
                                accentClasses[opt.accent].iconText,
                            ]"
                        >
                            <component :is="opt.icon" class="h-5 w-5" />
                        </div>
                        <span class="text-xs font-semibold">{{ opt.label }}</span>
                        <span
                            class="text-center text-[9px] leading-tight text-muted-foreground"
                            >{{ opt.sub }}</span
                        >
                    </button>
                </div>
            </div>
        </Transition>
    </Teleport>

    <!-- ===== More Navigation Sheet ===== -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200"
            leave-active-class="transition duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showMoreSheet"
                @click="showMoreSheet = false"
                class="fixed inset-0 z-[60] bg-black/50 backdrop-blur-sm md:hidden"
            />
        </Transition>
        <Transition
            enter-active-class="transition duration-300 ease-out"
            leave-active-class="transition duration-200 ease-in"
            enter-from-class="translate-y-full opacity-0"
            leave-to-class="translate-y-full opacity-0"
        >
            <div
                v-if="showMoreSheet"
                class="fixed right-4 left-4 z-[61] rounded-[28px] border border-border/40 bg-background p-5 shadow-2xl md:hidden"
                style="bottom: calc(7rem + env(safe-area-inset-bottom))"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold">All Pages</h3>
                    <button
                        @click="showMoreSheet = false"
                        class="rounded-full p-1.5 hover:bg-muted/50"
                    >
                        <X class="h-4 w-4 text-muted-foreground" />
                    </button>
                </div>
                <div class="max-h-[60vh] space-y-3 overflow-y-auto p-0.5">
                    <div v-for="group in moreGroups" :key="group.title">
                        <p
                            class="mb-1.5 px-1 text-[10px] font-bold text-muted-foreground"
                        >
                            {{ group.title }}
                        </p>
                        <div class="grid grid-cols-4 gap-2">
                            <button
                                v-for="item in group.items"
                                :key="item.title"
                                @click="navigateTo(item.href)"
                                class="flex flex-col items-center justify-center gap-1.5 rounded-2xl border border-border/30 bg-card/30 px-1 py-2.5 transition-colors hover:border-border/60 hover:bg-card/60 active:scale-95"
                                :class="
                                    isCurrentUrl(item.href)
                                        ? 'border-primary/40 bg-primary/5 ring-1 ring-primary/20'
                                        : ''
                                "
                            >
                                <div
                                    class="rounded-xl p-1.5"
                                    :class="
                                        isCurrentUrl(item.href)
                                            ? 'bg-primary/10 text-primary'
                                            : 'bg-muted/30 text-muted-foreground'
                                    "
                                >
                                    <component
                                        :is="item.icon"
                                        class="h-5 w-5"
                                    />
                                </div>
                                <span
                                    class="text-center text-[9px] leading-tight font-bold"
                                    :class="
                                        isCurrentUrl(item.href)
                                            ? 'text-primary'
                                            : 'text-foreground'
                                    "
                                    >{{ item.title }}</span
                                >
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
