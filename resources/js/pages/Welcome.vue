<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    BarChart3,
    CheckCheck,
    LayoutDashboard,
    Menu,
    Moon,
    PiggyBank,
    RefreshCw,
    ShieldCheck,
    Smartphone,
    Sun,
    Target,
    TrendingUp,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, home, login, pricing } from '@/routes';
import { absoluteUrl } from '@/utils/url';

const { resolvedAppearance, updateAppearance } = useAppearance();
useSmoothScroll();

const page = usePage();
const appUrl = computed(() => (page.props.appUrl as string) || '');
const isAuthenticated = computed(() => !!(page.props.auth as any)?.user);
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));

const ldWebsite = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'Finance Tracker',
        url: siteUrl.value,
        description:
            'Track your wallets, spending, budgets and goals in one calm dashboard.',
    }),
);

const ldOrganization = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Organization',
        name: 'Finance Tracker',
        url: siteUrl.value,
        logo: absoluteUrl('/apple-touch-icon.png', appUrl.value),
    }),
);

const ldBreadcrumb = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: [
            {
                '@type': 'ListItem',
                position: 1,
                name: 'Home',
                item: siteUrl.value,
            },
        ],
    }),
);

const mobileMenuOpen = ref(false);

const features = [
    {
        icon: LayoutDashboard,
        title: 'One clear overview',
        description:
            'See your balance, spending and savings at a glance. No clutter, no noise.',
    },
    {
        icon: TrendingUp,
        title: 'Expense tracking',
        description:
            'Log spending in seconds. Add receipts and keep every transaction in order.',
    },
    {
        icon: PiggyBank,
        title: 'Budgets that help',
        description:
            'Set a monthly limit and watch your progress. Know what is safe to spend today.',
    },
    {
        icon: Target,
        title: 'Goals and bills',
        description:
            'Plan for what matters. Track savings goals and upcoming bills in one place.',
    },
    {
        icon: BarChart3,
        title: 'Simple reports',
        description:
            'Clear charts show where your money goes. Export your data to CSV anytime.',
    },
    {
        icon: ShieldCheck,
        title: 'Private by default',
        description:
            'Your numbers are yours. No ads, no data selling, no hidden tracking.',
    },
];

const steps = [
    {
        number: '01',
        title: 'Sign in in one click',
        description:
            'Use Google or GitHub. No forms and no new password to remember.',
        icon: RefreshCw,
    },
    {
        number: '02',
        title: 'Set up with a short chat',
        description:
            'Fin asks a few simple questions and adds your first wallet for you.',
        icon: LayoutDashboard,
    },
    {
        number: '03',
        title: 'See your full picture',
        description:
            'Add income and expenses. Get clear insights and stay on track.',
        icon: TrendingUp,
    },
];

const toggleTheme = (event: MouseEvent) => {
    const newTheme = resolvedAppearance.value === 'dark' ? 'light' : 'dark';

    if (!document.startViewTransition) {
        updateAppearance(newTheme);
        return;
    }

    const x = event.clientX;
    const y = event.clientY;
    const endRadius = Math.hypot(
        Math.max(x, innerWidth - x),
        Math.max(y, innerHeight - y),
    );

    const transition = document.startViewTransition(() => {
        updateAppearance(newTheme);
    });

    transition.ready.then(() => {
        const clipPath = [
            `circle(0px at ${x}px ${y}px)`,
            `circle(${endRadius}px at ${x}px ${y}px)`,
        ];

        document.documentElement.animate(
            {
                clipPath:
                    newTheme === 'dark' ? [...clipPath].reverse() : clipPath,
            },
            {
                duration: 500,
                easing: 'ease-in-out',
                pseudoElement:
                    newTheme === 'dark'
                        ? '::view-transition-old(root)'
                        : '::view-transition-new(root)',
            },
        );
    });
};
</script>

<template>
    <Head title="Finance Tracker — Master Your Wealth">
        <meta
            name="description"
            content="A calm personal finance dashboard. Track wallets, spending, budgets and goals in one place. Sign in with Google or GitHub."
        />
        <meta
            name="keywords"
            content="finance tracker, personal finance, budgeting app, expense tracker, wealth management, financial dashboard"
        />
        <link rel="canonical" :href="absoluteUrl('/', appUrl)" />

        <meta
            property="og:title"
            content="Finance Tracker — Master Your Wealth"
        />
        <meta
            property="og:description"
            content="Track your wallets, spending, budgets and goals in one calm dashboard."
        />
        <meta property="og:type" content="website" />
        <meta property="og:url" :content="absoluteUrl('/', appUrl)" />
        <meta property="og:site_name" content="Finance Tracker" />
        <meta property="og:locale" content="en_US" />

        <component :is="'script'" type="application/ld+json">
            {{ ldWebsite }}
        </component>
        <component :is="'script'" type="application/ld+json">
            {{ ldOrganization }}
        </component>
        <component :is="'script'" type="application/ld+json">
            {{ ldBreadcrumb }}
        </component>
    </Head>

    <div class="flex min-h-screen flex-col overflow-x-hidden bg-background">
        <!-- ============ HEADER ============ -->
        <header
            class="fixed top-0 right-0 left-0 z-50 border-b border-border/40 bg-background/80 backdrop-blur-xl"
        >
            <div
                class="mx-auto flex h-16 w-full max-w-7xl items-center justify-between px-4 sm:h-18 sm:px-8"
            >
                <Link :href="home()" class="flex items-center gap-2.5">
                    <div
                        class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary shadow-sm"
                    >
                        <ArrowUpRight
                            class="size-4.5 text-primary-foreground"
                        />
                    </div>
                    <span
                        class="font-display text-base font-semibold text-foreground sm:text-lg"
                    >
                        Finance Tracker
                    </span>
                </Link>

                <!-- Desktop nav -->
                <nav class="hidden items-center gap-1 md:flex">
                    <a
                        href="#features"
                        class="rounded-xl px-4 py-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        Features
                    </a>
                    <a
                        href="#how-it-works"
                        class="rounded-xl px-4 py-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        How it works
                    </a>
                    <Link
                        :href="pricing()"
                        class="rounded-xl px-4 py-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        Pricing
                    </Link>
                    <div class="mx-2 h-6 w-px bg-border/60"></div>
                    <template v-if="isAuthenticated">
                        <Link
                            :href="dashboard()"
                            class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                        >
                            Open dashboard
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            :href="login()"
                            class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.98]"
                        >
                            Sign in
                        </Link>
                    </template>
                    <button
                        type="button"
                        @click="toggleTheme"
                        class="ml-1 inline-flex items-center justify-center rounded-full border border-border/60 bg-card p-2.5 text-foreground transition-colors hover:bg-muted"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="h-4 w-4"
                        />
                        <Moon v-else class="h-4 w-4" />
                    </button>
                </nav>

                <!-- Mobile controls -->
                <div class="flex items-center gap-2 md:hidden">
                    <button
                        type="button"
                        @click="toggleTheme"
                        class="inline-flex items-center justify-center rounded-full border border-border/60 bg-card p-2 text-foreground transition-colors hover:bg-muted"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="h-4 w-4"
                        />
                        <Moon v-else class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="inline-flex items-center justify-center rounded-full border border-border/60 bg-card p-2 text-foreground transition-colors hover:bg-muted"
                        aria-label="Toggle menu"
                    >
                        <Menu v-if="!mobileMenuOpen" class="h-5 w-5" />
                        <X v-else class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <!-- Mobile menu -->
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="-translate-y-2 opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="-translate-y-2 opacity-0"
            >
                <div
                    v-if="mobileMenuOpen"
                    class="border-t border-border/40 bg-background/95 backdrop-blur-xl md:hidden"
                >
                    <div class="space-y-1 px-4 py-4">
                        <a
                            href="#features"
                            @click="mobileMenuOpen = false"
                            class="block rounded-xl px-4 py-3 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                        >
                            Features
                        </a>
                        <a
                            href="#how-it-works"
                            @click="mobileMenuOpen = false"
                            class="block rounded-xl px-4 py-3 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                        >
                            How it works
                        </a>
                        <Link
                            :href="pricing()"
                            @click="mobileMenuOpen = false"
                            class="block rounded-xl px-4 py-3 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                        >
                            Pricing
                        </Link>
                        <div class="pt-2">
                            <Link
                                v-if="!isAuthenticated"
                                :href="login()"
                                @click="mobileMenuOpen = false"
                                class="block w-full rounded-xl bg-primary px-5 py-3 text-center text-sm font-bold text-primary-foreground"
                            >
                                Sign in
                            </Link>
                            <Link
                                v-else
                                :href="dashboard()"
                                @click="mobileMenuOpen = false"
                                class="block w-full rounded-xl bg-primary px-5 py-3 text-center text-sm font-bold text-primary-foreground"
                            >
                                Open dashboard
                            </Link>
                        </div>
                    </div>
                </div>
            </Transition>
        </header>

        <div class="h-16 sm:h-18"></div>

        <!-- ============ HERO ============ -->
        <section class="relative overflow-hidden py-16 sm:py-20 lg:py-24">
            <!-- Ambient decoration -->
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-0"
            >
                <div
                    class="absolute -top-32 left-1/2 h-[420px] w-[760px] -translate-x-1/2 rounded-full bg-primary/10 blur-3xl"
                />
                <div
                    class="absolute right-0 bottom-0 h-64 w-64 translate-x-1/3 translate-y-1/3 rounded-full bg-primary/5 blur-3xl"
                />
            </div>

            <div
                class="relative mx-auto grid w-full max-w-7xl items-center gap-12 px-4 sm:px-8 lg:grid-cols-[1.05fr_0.95fr] lg:gap-14"
            >
                <!-- Left: copy -->
                <div class="max-w-xl animate-fade-up space-y-7">
                    <div
                        class="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/10 px-3.5 py-1.5 text-[11px] font-bold text-primary"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-primary" />
                        Personal finance, made calm
                    </div>

                    <h1
                        class="font-display text-4xl leading-[1.02] font-semibold tracking-tight text-foreground sm:text-5xl lg:text-6xl"
                    >
                        Know where your
                        <span class="text-primary">money</span> goes.
                    </h1>

                    <p
                        class="max-w-lg text-base leading-relaxed font-medium text-muted-foreground sm:text-lg"
                    >
                        Track wallets, spending, budgets and goals in one simple
                        dashboard. Start in under a minute.
                    </p>

                    <div class="flex flex-wrap items-center gap-3">
                        <Link
                            :href="isAuthenticated ? dashboard() : login()"
                            class="group inline-flex items-center justify-center rounded-2xl bg-primary px-7 py-3.5 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                        >
                            {{ isAuthenticated ? 'Open dashboard' : 'Get started free' }}
                            <ArrowRight
                                class="ml-2 size-4 transition-transform group-hover:translate-x-1"
                            />
                        </Link>
                        <a
                            href="#features"
                            class="inline-flex items-center justify-center rounded-2xl border border-border/60 bg-card/60 px-7 py-3.5 text-sm font-bold text-foreground backdrop-blur-sm transition-colors hover:bg-muted active:scale-[0.98]"
                        >
                            See features
                        </a>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-border/40 pt-5 text-xs font-semibold text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCheck class="size-3.5 text-primary" />
                            Sign in with Google or GitHub
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCheck class="size-3.5 text-primary" />
                            No credit card needed
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCheck class="size-3.5 text-primary" />
                            Your data stays private
                        </span>
                    </div>
                </div>

                <!-- Right: dashboard preview cards -->
                <div
                    class="relative flex w-full flex-col gap-4 select-none sm:gap-5 lg:pl-6"
                >
                    <div
                        class="preview-card w-full max-w-[320px] self-end rounded-[26px] border border-border/60 bg-card/80 p-5 shadow-xl backdrop-blur-md sm:max-w-[340px] sm:p-6 lg:mr-10"
                    >
                        <div class="mb-4 flex items-center justify-between">
                            <p
                                class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                            >
                                Net worth
                            </p>
                            <div
                                class="flex size-8 items-center justify-center rounded-full bg-fin-gain/10"
                            >
                                <ArrowUpRight
                                    class="size-4 text-fin-gain"
                                />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <p
                                class="font-display text-3xl font-semibold text-foreground sm:text-4xl"
                            >
                                ₱245,600
                            </p>
                            <p class="text-[11px] font-bold text-fin-gain">
                                +₱12,400 this month
                            </p>
                        </div>
                        <div class="mt-5 flex gap-1.5">
                            <div
                                v-for="(bar, index) in [40, 70, 50, 90, 60]"
                                :key="index"
                                class="h-2.5 flex-1 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary/50"
                                    :style="{ width: bar + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="preview-card w-full max-w-[280px] self-start rounded-[26px] border border-border/60 bg-card/80 p-5 shadow-xl backdrop-blur-md sm:max-w-[300px] lg:ml-4"
                    >
                        <div class="mb-3.5 flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <Target class="size-4 text-primary" />
                                <p
                                    class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                                >
                                    Budget
                                </p>
                            </div>
                            <span
                                class="rounded-full bg-fin-gain/10 px-2 py-0.5 text-[10px] font-semibold text-fin-gain"
                            >
                                65%
                            </span>
                        </div>
                        <div
                            class="my-3.5 h-2.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary"
                                style="width: 65%"
                            ></div>
                        </div>
                        <div
                            class="flex justify-between font-mono text-[11px]"
                        >
                            <span class="font-bold text-muted-foreground"
                                >₱13,000</span
                            >
                            <span class="font-semibold text-foreground"
                                >₱20,000</span
                            >
                        </div>
                    </div>

                    <div
                        class="preview-card w-full max-w-[280px] self-end rounded-[26px] border border-border/60 bg-card/80 p-5 shadow-xl backdrop-blur-md sm:max-w-[300px] lg:mr-4"
                    >
                        <div class="mb-3.5 flex items-center gap-3">
                            <div
                                class="flex size-10 items-center justify-center rounded-2xl bg-fin-loss/10"
                            >
                                <TrendingUp
                                    class="size-4.5 rotate-180 text-fin-loss"
                                />
                            </div>
                            <div>
                                <p
                                    class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                                >
                                    Latest spend
                                </p>
                                <p class="text-sm font-bold text-foreground">
                                    Coffee &amp; dining
                                </p>
                            </div>
                        </div>
                        <div class="flex items-end justify-between">
                            <p
                                class="font-display text-2xl font-semibold text-fin-loss"
                            >
                                -₱850.00
                            </p>
                            <span
                                class="mb-0.5 text-[10px] font-bold text-muted-foreground"
                                >Today</span
                            >
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ FEATURES ============ -->
        <section id="features" class="relative scroll-mt-24 py-16 sm:py-24">
            <div class="mx-auto w-full max-w-7xl px-4 sm:px-8">
                <div class="mx-auto mb-12 max-w-2xl text-center sm:mb-16">
                    <div
                        class="mb-5 inline-flex items-center gap-2 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        Everything you need
                    </div>
                    <h2
                        class="font-display text-3xl font-semibold text-foreground sm:text-4xl md:text-5xl"
                    >
                        Simple tools for
                        <span class="text-primary">clear money</span> decisions
                    </h2>
                    <p
                        class="mx-auto mt-4 max-w-lg text-sm leading-relaxed font-medium text-muted-foreground sm:text-base"
                    >
                        From the first peso you log to your long-term goals, the
                        basics are all here.
                    </p>
                </div>

                <div
                    class="grid gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3 lg:gap-6"
                >
                    <div
                        v-for="feature in features"
                        :key="feature.title"
                        class="feature-card group rounded-2xl border border-border/60 bg-card p-6 transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/30 sm:rounded-3xl sm:p-7"
                    >
                        <div
                            class="mb-5 flex size-11 items-center justify-center rounded-xl border border-border/60 bg-background text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                        >
                            <component :is="feature.icon" class="size-5" />
                        </div>
                        <h3 class="font-display text-base font-bold sm:text-lg">
                            {{ feature.title }}
                        </h3>
                        <p
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ feature.description }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ HOW IT WORKS ============ -->
        <section
            id="how-it-works"
            class="relative scroll-mt-24 border-y border-border/40 bg-muted/20 py-16 sm:py-24"
        >
            <div class="mx-auto w-full max-w-7xl px-4 sm:px-8">
                <div class="mx-auto mb-12 max-w-2xl text-center sm:mb-16">
                    <div
                        class="mb-5 inline-flex items-center gap-2 rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        Simple process
                    </div>
                    <h2
                        class="font-display text-3xl font-semibold text-foreground sm:text-4xl md:text-5xl"
                    >
                        Start in <span class="text-primary">three</span> easy
                        steps
                    </h2>
                    <p
                        class="mx-auto mt-4 max-w-lg text-sm leading-relaxed font-medium text-muted-foreground sm:text-base"
                    >
                        No long forms. No complicated setup. Just a short chat
                        to get you going.
                    </p>
                </div>

                <div
                    class="relative mx-auto grid max-w-5xl gap-5 sm:gap-6 md:grid-cols-3"
                >
                    <div
                        v-for="step in steps"
                        :key="step.number"
                        class="step-card relative rounded-3xl border border-border/60 bg-card p-6 text-center sm:p-7"
                    >
                        <div
                            class="mx-auto mb-5 flex size-14 items-center justify-center rounded-full border border-primary/25 bg-primary/10 text-primary"
                        >
                            <component :is="step.icon" class="size-5.5" />
                        </div>
                        <p
                            class="text-[11px] font-bold tracking-wide text-primary/70"
                        >
                            Step {{ step.number }}
                        </p>
                        <h3
                            class="font-display mt-2 text-lg font-bold text-foreground sm:text-xl"
                        >
                            {{ step.title }}
                        </h3>
                        <p
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ step.description }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ CTA ============ -->
        <section class="relative py-16 sm:py-24">
            <div class="mx-auto w-full max-w-4xl px-4 sm:px-8">
                <div
                    class="relative overflow-hidden rounded-3xl border border-primary/15 bg-card p-8 text-center shadow-sm sm:rounded-[36px] sm:p-12"
                >
                    <div
                        aria-hidden="true"
                        class="pointer-events-none absolute inset-0"
                    >
                        <div
                            class="absolute -top-24 left-1/2 h-56 w-[520px] -translate-x-1/2 rounded-full bg-primary/10 blur-3xl"
                        />
                    </div>
                    <div class="relative z-10">
                        <div
                            class="inline-flex items-center gap-2 rounded-full border border-border/60 bg-background/70 px-3 py-1.5 text-[10px] font-bold text-muted-foreground"
                        >
                            <CheckCheck class="size-3 text-primary" />
                            Free to start
                        </div>
                        <h2
                            class="font-display mt-5 text-3xl font-semibold text-foreground sm:text-4xl"
                        >
                            Ready to see your full
                            <span class="text-primary">picture</span>?
                        </h2>
                        <p
                            class="mx-auto mt-3 max-w-md text-sm leading-relaxed font-medium text-muted-foreground sm:text-base"
                        >
                            Sign in with Google or GitHub, answer a few quick
                            questions, and your dashboard is ready.
                        </p>
                        <div class="mt-7 flex justify-center">
                            <Link
                                :href="isAuthenticated ? dashboard() : login()"
                                class="group inline-flex items-center justify-center rounded-2xl bg-primary px-8 py-4 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            >
                                {{ isAuthenticated ? 'Open dashboard' : 'Get started free' }}
                                <ArrowRight
                                    class="ml-2 size-4 transition-transform group-hover:translate-x-1"
                                />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ FOOTER ============ -->
        <footer class="border-t border-border/40 py-10 sm:py-12">
            <div class="mx-auto w-full max-w-7xl px-4 sm:px-8">
                <div
                    class="flex flex-col items-center justify-between gap-6 sm:flex-row"
                >
                    <div class="flex items-center gap-2.5">
                        <div
                            class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary"
                        >
                            <ArrowUpRight
                                class="size-4 text-primary-foreground"
                            />
                        </div>
                        <span class="font-display text-sm font-semibold">
                            Finance Tracker
                        </span>
                    </div>

                    <nav
                        class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs font-semibold text-muted-foreground"
                    >
                        <a href="#features" class="hover:text-foreground"
                            >Features</a
                        >
                        <a href="#how-it-works" class="hover:text-foreground"
                            >How it works</a
                        >
                        <Link :href="pricing()" class="hover:text-foreground"
                            >Pricing</Link
                        >
                        <Link href="/privacy" class="hover:text-foreground"
                            >Privacy</Link
                        >
                        <Link href="/terms" class="hover:text-foreground"
                            >Terms</Link
                        >
                    </nav>
                </div>

                <div
                    class="mt-8 flex flex-col items-center justify-between gap-3 border-t border-border/40 pt-6 text-[11px] font-medium text-muted-foreground sm:flex-row"
                >
                    <p>
                        &copy; {{ new Date().getFullYear() }} Finance Tracker.
                        All rights reserved.
                    </p>
                    <div class="flex items-center gap-4">
                        <span class="inline-flex items-center gap-1.5">
                            <Smartphone class="size-3" />
                            Mobile ready
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <ShieldCheck class="size-3" />
                            Privacy first
                        </span>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.feature-card,
.step-card,
.preview-card {
    transition:
        transform 0.25s ease-out,
        box-shadow 0.25s ease-out,
        border-color 0.25s ease-out;
}

html {
    scroll-behavior: smooth;
}
</style>
