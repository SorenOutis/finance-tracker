<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    CalendarDays,
    CalendarRange,
    CreditCard,
    Download,
    Grid3x3,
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
    Tags,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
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

const billsItem: BottomNavItem = {
    title: 'Bills',
    href: '/bills',
    icon: CalendarClock,
};

const rightNavItems: BottomNavItem[] = [walletsItem, billsItem];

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
        title: 'AI',
        items: [
            { title: 'Copilot', href: '/copilot', icon: Sparkles },
            { title: 'AI Insights', href: '/insights', icon: Lightbulb },
            { title: 'Forecast', href: '/forecast', icon: TrendingUp },
            { title: 'Simulator', href: '/simulator', icon: SlidersHorizontal },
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

const bottomNavItems = [...primaryNavItems, ...rightNavItems];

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

const radialRadius = 160;
const radialStartAngle = 150;
const radialEndAngle = 30;
const radialCircleRadius = 22;
const radialLabelHeight = 14;
const radialLabelGap = 4;

const radialItems = (() => {
    const total = moreItems.length;
    const positions = moreItems.map((item, index) => {
        const angle =
            total === 1
                ? 90
                : radialStartAngle -
                  ((radialStartAngle - radialEndAngle) / (total - 1)) * index;
        const radians = (angle * Math.PI) / 180;

        return {
            item,
            x: Math.round(radialRadius * Math.cos(radians)),
            y: -Math.round(radialRadius * Math.sin(radians)),
        };
    });

    const hitsCircle = (
        left: number,
        right: number,
        top: number,
        bottom: number,
        cx: number,
        cy: number,
    ) =>
        left < cx + radialCircleRadius &&
        right > cx - radialCircleRadius &&
        top < cy + radialCircleRadius &&
        bottom > cy - radialCircleRadius;

    const hitsOtherCircle = (
        index: number,
        left: number,
        right: number,
        top: number,
        bottom: number,
    ) =>
        positions.some(
            (other, otherIndex) =>
                otherIndex !== index &&
                hitsCircle(left, right, top, bottom, other.x, other.y),
        );

    return positions.map(({ item, x, y }, index) => {
        const halfWidth = item.title.length * 2.45 + 2.5;
        const left = x - halfWidth;
        const right = x + halfWidth;
        const belowTop = y + radialCircleRadius + radialLabelGap;
        const belowBottom = belowTop + radialLabelHeight;
        const aboveBottom = y - radialCircleRadius - radialLabelGap;
        const aboveTop = aboveBottom - radialLabelHeight;
        const belowBlocked = hitsOtherCircle(
            index,
            left,
            right,
            belowTop,
            belowBottom,
        );
        const aboveBlocked = hitsOtherCircle(
            index,
            left,
            right,
            aboveTop,
            aboveBottom,
        );

        return {
            ...item,
            x,
            y,
            labelAbove: belowBlocked && !aboveBlocked,
        };
    });
})();

const itemActive = (item: BottomNavItem) =>
    isCurrentUrl(item.href) ||
    (item.match ?? []).some((path) => isCurrentUrl(path));

const isMoreActive = () => moreItems.some((item) => isCurrentUrl(item.href));

const showMoreMenu = ref(false);

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        showMoreMenu.value = false;
    }
};

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-200"
        leave-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
    >
        <div
            v-if="showMoreMenu"
            aria-hidden="true"
            class="fixed inset-0 z-40 bg-background/50 backdrop-blur-[2px] md:hidden"
            @click="showMoreMenu = false"
        />
    </Transition>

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

            <!-- ===== Center More Button ===== -->
            <div
                class="relative mx-1 -mt-6 flex flex-col items-center"
                @click.stop
            >
                <button
                    type="button"
                    @click="showMoreMenu = !showMoreMenu"
                    :aria-expanded="showMoreMenu"
                    aria-label="More"
                    class="flex h-14 w-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xl ring-4 ring-background transition-transform active:scale-90"
                >
                    <Grid3x3
                        class="h-6 w-6 transition-transform duration-300"
                        :class="showMoreMenu ? 'rotate-90' : ''"
                    />
                </button>
                <span
                    class="mt-1 text-[10px] font-bold"
                    :class="
                        isMoreActive() || showMoreMenu
                            ? 'text-primary'
                            : 'text-foreground'
                    "
                    >More</span
                >

                <!-- ===== Radial Menu ===== -->
                <Link
                    v-for="(item, index) in radialItems"
                    :key="item.title"
                    :href="item.href"
                    :aria-current="isCurrentUrl(item.href) ? 'page' : undefined"
                    :aria-hidden="!showMoreMenu"
                    :tabindex="showMoreMenu ? 0 : -1"
                    class="absolute top-7 left-1/2 flex h-11 w-11 items-center justify-center rounded-full border shadow-lg transition-all duration-300 ease-out"
                    :class="[
                        showMoreMenu
                            ? 'pointer-events-auto'
                            : 'pointer-events-none',
                        isCurrentUrl(item.href)
                            ? 'border-primary/40 bg-primary/10 text-primary'
                            : 'border-border/40 bg-card text-foreground',
                    ]"
                    :style="{
                        transform: showMoreMenu
                            ? `translate(calc(-50% + ${item.x}px), calc(-50% + ${item.y}px))`
                            : 'translate(-50%, -50%) scale(0.2)',
                        opacity: showMoreMenu ? 1 : 0,
                        transitionDelay: `${
                            showMoreMenu
                                ? index * 40
                                : (radialItems.length - 1 - index) * 25
                        }ms`,
                    }"
                    @click="showMoreMenu = false"
                >
                    <component :is="item.icon" class="h-5 w-5" />
                    <span
                        class="pointer-events-none absolute w-max max-w-[70px] truncate text-center text-[10px] font-semibold whitespace-nowrap text-foreground"
                        :class="
                            item.labelAbove
                                ? 'bottom-full mb-1'
                                : 'top-full mt-1'
                        "
                        >{{ item.title }}</span
                    >
                </Link>
            </div>

            <Link
                v-for="item in rightNavItems"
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
        </div>
    </nav>
</template>
