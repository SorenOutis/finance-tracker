<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import {
    ArrowDown,
    ArrowRight,
    ArrowUpRight,
    Banknote,
    BarChart3,
    Check,
    Coffee,
    LayoutDashboard,
    Menu,
    Moon,
    PiggyBank,
    Receipt,
    ShieldCheck,
    ShoppingBasket,
    Smartphone,
    Sun,
    Target,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, home, login, pricing } from '@/routes';
import { absoluteUrl } from '@/utils/url';

const { resolvedAppearance, updateAppearance } = useAppearance();
const { lenis } = useSmoothScroll();

const page = usePage();
const appUrl = computed(() => (page.props.appUrl as string) || '');
const isAuthenticated = computed(() => !!(page.props.auth as any)?.user);
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));
const currentYear = new Date().getFullYear();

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

const rootRef = ref<HTMLElement | null>(null);
const mobileMenuOpen = ref(false);
const scrolled = ref(false);

const steps = [
    {
        number: '01',
        title: 'Sign in in one click',
        description:
            'Use Google or GitHub. No forms and no new password to remember.',
    },
    {
        number: '02',
        title: 'Set up with a short chat',
        description:
            'Fin asks a few simple questions and adds your first wallet for you.',
    },
    {
        number: '03',
        title: 'See your full picture',
        description:
            'Add income and expenses. Get clear insights and stay on track.',
    },
];

const marqueeItems = [
    { label: 'Wallets', editorial: false },
    { label: 'Budgets', editorial: true },
    { label: 'Goals', editorial: false },
    { label: 'Bills', editorial: false },
    { label: 'Reports', editorial: true },
    { label: 'Forecast', editorial: false },
    { label: 'CSV import', editorial: false },
];

const spendingBars = [
    { month: 'Oct', height: 38 },
    { month: 'Nov', height: 54 },
    { month: 'Dec', height: 46 },
    { month: 'Jan', height: 68 },
    { month: 'Feb', height: 58 },
    { month: 'Mar', height: 82 },
    { month: 'Apr', height: 96 },
];

const reportCategories = [
    { label: 'Essentials', amount: '₱21,400', percent: 42 },
    { label: 'Lifestyle', amount: '₱15,800', percent: 31 },
    { label: 'Savings', amount: '₱13,800', percent: 27 },
];

let animationContext: gsap.Context | null = null;
let motionMedia: gsap.MatchMedia | null = null;

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const handleScroll = () => {
    scrolled.value = window.scrollY > 8;
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        mobileMenuOpen.value = false;
    }
};

const handleResize = () => {
    if (window.innerWidth >= 768) {
        mobileMenuOpen.value = false;
    }
};

const goTo = (hash: string) => {
    mobileMenuOpen.value = false;

    const target = document.querySelector<HTMLElement>(hash);
    if (!target) {
        return;
    }

    if (lenis.value && !prefersReducedMotion()) {
        lenis.value.start();
        lenis.value.scrollTo(target, { duration: 1.2 });
    } else {
        target.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }
};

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

watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';

    if (open) {
        lenis.value?.stop();
    } else {
        lenis.value?.start();
    }
});

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', handleResize);
    handleScroll();

    if (prefersReducedMotion()) {
        return;
    }

    gsap.registerPlugin(ScrollTrigger);

    animationContext = gsap.context(() => {
        gsap.utils.toArray<HTMLElement>('[data-reveal]').forEach((element) => {
            gsap.from(element, {
                y: 28,
                opacity: 0,
                duration: 0.8,
                ease: 'power3.out',
                delay: Number(element.dataset.revealDelay ?? 0),
                scrollTrigger: {
                    trigger: element,
                    start: 'top 86%',
                    once: true,
                },
            });
        });

        gsap.utils.toArray<HTMLElement>('[data-grow-bar]').forEach((bar) => {
            gsap.from(bar, {
                scaleY: 0,
                transformOrigin: 'bottom center',
                duration: 0.9,
                ease: 'power3.out',
                scrollTrigger: {
                    trigger: bar,
                    start: 'top 92%',
                    once: true,
                },
            });
        });

        gsap.utils.toArray<HTMLElement>('[data-grow-bar-x]').forEach((bar) => {
            gsap.from(bar, {
                scaleX: 0,
                transformOrigin: 'left center',
                duration: 1,
                ease: 'power3.out',
                scrollTrigger: {
                    trigger: bar,
                    start: 'top 92%',
                    once: true,
                },
            });
        });

        gsap.utils
            .toArray<SVGCircleElement>('[data-ring-progress]')
            .forEach((ring) => {
                gsap.from(ring, {
                    strokeDashoffset: 100,
                    duration: 1.3,
                    ease: 'power3.out',
                    scrollTrigger: {
                        trigger: ring,
                        start: 'top 92%',
                        once: true,
                    },
                });
            });

        gsap.utils
            .toArray<SVGPathElement>('[data-draw-line]')
            .forEach((path) => {
                const length = path.getTotalLength();

                gsap.set(path, {
                    strokeDasharray: length,
                    strokeDashoffset: length,
                });

                gsap.to(path, {
                    strokeDashoffset: 0,
                    duration: 1.8,
                    ease: 'power2.inOut',
                    delay: 0.45,
                });
            });

        motionMedia = gsap.matchMedia();

        motionMedia.add('(min-width: 1024px)', () => {
            gsap.fromTo(
                '.hero-device-tilt',
                { rotateY: -14, rotateX: 5, y: 0 },
                {
                    rotateY: -4,
                    rotateX: 0,
                    y: -36,
                    ease: 'none',
                    scrollTrigger: {
                        trigger: '.hero',
                        start: 'top top',
                        end: 'bottom top',
                        scrub: 1,
                    },
                },
            );
        });
    }, rootRef);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleResize);
    animationContext?.revert();
    motionMedia?.revert();
    document.body.style.overflow = '';
});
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

    <div
        ref="rootRef"
        class="welcome min-h-screen overflow-x-hidden bg-white text-black selection:bg-black selection:text-white dark:bg-black dark:text-white dark:selection:bg-white dark:selection:text-black"
    >
        <a
            href="#main"
            class="sr-only z-[60] rounded-full bg-black px-5 py-3 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:top-4 focus:left-4 dark:bg-white dark:text-black"
        >
            Skip to content
        </a>

        <!-- ============ HEADER ============ -->
        <header
            class="fixed inset-x-0 top-0 z-50 border-b transition-colors duration-300"
            :class="
                scrolled || mobileMenuOpen
                    ? 'border-black/10 bg-white/85 backdrop-blur-xl dark:border-white/10 dark:bg-black/85'
                    : 'border-transparent bg-transparent'
            "
        >
            <div
                class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-5 sm:px-8"
            >
                <Link
                    :href="home()"
                    class="group flex items-center gap-2.5"
                    aria-label="Finance Tracker home"
                >
                    <span
                        class="flex size-9 items-center justify-center rounded-[11px] bg-black text-white transition-transform duration-300 group-hover:rotate-6 dark:bg-white dark:text-black"
                    >
                        <ArrowUpRight class="size-4" :stroke-width="2.5" />
                    </span>
                    <span class="text-[15px] font-semibold tracking-[-0.02em]">
                        Finance Tracker
                    </span>
                </Link>

                <!-- Desktop nav -->
                <nav
                    aria-label="Primary"
                    class="absolute left-1/2 hidden -translate-x-1/2 items-center gap-1 md:flex"
                >
                    <a
                        href="#features"
                        @click.prevent="goTo('#features')"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Features
                    </a>
                    <a
                        href="#how-it-works"
                        @click.prevent="goTo('#how-it-works')"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        How it works
                    </a>
                    <Link
                        :href="pricing()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Pricing
                    </Link>
                </nav>

                <!-- Desktop actions -->
                <div class="hidden items-center gap-2 md:flex">
                    <button
                        type="button"
                        @click="toggleTheme"
                        class="inline-flex size-9 items-center justify-center rounded-full border border-black/10 text-black transition-colors hover:bg-black/[0.05] dark:border-white/15 dark:text-white dark:hover:bg-white/[0.08]"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="size-4"
                        />
                        <Moon v-else class="size-4" />
                    </button>

                    <Link
                        :href="isAuthenticated ? dashboard() : login()"
                        class="inline-flex h-9 items-center justify-center rounded-full bg-black px-5 text-sm font-medium text-white transition-all hover:bg-black/80 active:scale-[0.97] dark:bg-white dark:text-black dark:hover:bg-white/85"
                    >
                        {{ isAuthenticated ? 'Open dashboard' : 'Sign in' }}
                    </Link>
                </div>

                <!-- Mobile actions -->
                <div class="flex items-center gap-2 md:hidden">
                    <button
                        type="button"
                        @click="toggleTheme"
                        class="inline-flex size-10 items-center justify-center rounded-full border border-black/10 text-black transition-colors hover:bg-black/[0.05] dark:border-white/15 dark:text-white dark:hover:bg-white/[0.08]"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="size-4"
                        />
                        <Moon v-else class="size-4" />
                    </button>
                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="inline-flex size-10 items-center justify-center rounded-full border border-black/10 text-black transition-colors hover:bg-black/[0.05] dark:border-white/15 dark:text-white dark:hover:bg-white/[0.08]"
                        :aria-label="
                            mobileMenuOpen ? 'Close menu' : 'Open menu'
                        "
                        :aria-expanded="mobileMenuOpen"
                        aria-controls="mobile-menu"
                    >
                        <X v-if="mobileMenuOpen" class="size-5" />
                        <Menu v-else class="size-5" />
                    </button>
                </div>
            </div>

            <!-- Mobile menu -->
            <Teleport to="body">
                <Transition
                    enter-active-class="transition duration-300 ease-out"
                    enter-from-class="-translate-y-3 opacity-0"
                    enter-to-class="translate-y-0 opacity-100"
                    leave-active-class="transition duration-200 ease-in"
                    leave-from-class="translate-y-0 opacity-100"
                    leave-to-class="-translate-y-3 opacity-0"
                >
                    <div
                        v-if="mobileMenuOpen"
                        id="mobile-menu"
                        class="fixed inset-x-0 top-16 bottom-0 z-40 flex flex-col justify-between overflow-y-auto border-t border-black/10 bg-white px-5 pt-4 pb-10 md:hidden dark:border-white/10 dark:bg-black"
                    >
                        <nav
                            aria-label="Mobile"
                            class="flex flex-col divide-y divide-black/10 dark:divide-white/10"
                        >
                            <a
                                href="#features"
                                @click.prevent="goTo('#features')"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Features
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </a>
                            <a
                                href="#how-it-works"
                                @click.prevent="goTo('#how-it-works')"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                How it works
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </a>
                            <Link
                                :href="pricing()"
                                @click="mobileMenuOpen = false"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Pricing
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </Link>
                        </nav>

                        <div class="space-y-4 pt-8">
                            <Link
                                :href="isAuthenticated ? dashboard() : login()"
                                class="flex h-13 w-full items-center justify-center rounded-full bg-black text-base font-medium text-white dark:bg-white dark:text-black"
                            >
                                {{
                                    isAuthenticated
                                        ? 'Open dashboard'
                                        : 'Get started free'
                                }}
                            </Link>
                            <p
                                class="text-center text-xs font-medium text-black/50 dark:text-white/50"
                            >
                                Free to start · Google or GitHub sign-in
                            </p>
                        </div>
                    </div>
                </Transition>
            </Teleport>
        </header>

        <main id="main">
            <!-- ============ HERO ============ -->
            <section
                class="hero relative overflow-hidden pt-28 pb-16 sm:pt-36 sm:pb-24 lg:pt-40 lg:pb-28"
            >
                <!-- Decorative background mark -->
                <span
                    aria-hidden="true"
                    class="font-editorial pointer-events-none absolute top-24 right-[-3rem] hidden text-[28rem] leading-[0.65] text-black/[0.035] italic select-none lg:block dark:text-white/[0.05]"
                >
                    &amp;
                </span>

                <div
                    class="relative z-10 mx-auto grid w-full max-w-6xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-[1.04fr_0.96fr] lg:gap-10"
                >
                    <!-- Copy -->
                    <div class="max-w-xl">
                        <p
                            class="animate-fade-up flex items-center gap-3 text-sm font-medium text-black/55 dark:text-white/55"
                        >
                            <span
                                class="h-px w-8 bg-black/30 dark:bg-white/30"
                            ></span>
                            Personal finance, made calm
                        </p>

                        <h1
                            class="mt-6 text-[clamp(2.75rem,6.4vw,5.25rem)] leading-[0.94] font-semibold tracking-[-0.045em]"
                        >
                            <span class="line-mask">
                                <span class="hero-line">Your money,</span>
                            </span>
                            <span class="line-mask">
                                <span
                                    class="hero-line"
                                    style="animation-delay: 0.12s"
                                >
                                    in
                                    <em
                                        class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em] italic"
                                    >
                                        plain sight.
                                    </em>
                                </span>
                            </span>
                        </h1>

                        <p
                            class="animate-fade-up stagger-2 mt-7 max-w-md text-base leading-relaxed text-black/60 sm:text-lg dark:text-white/60"
                        >
                            Track wallets, spending, budgets and goals in one
                            calm dashboard. Start in under a minute.
                        </p>

                        <div
                            class="animate-fade-up stagger-3 mt-9 flex flex-wrap items-center gap-3"
                        >
                            <Link
                                :href="isAuthenticated ? dashboard() : login()"
                                class="group inline-flex h-12 items-center justify-center gap-2 rounded-full bg-black px-7 text-sm font-medium text-white transition-all hover:bg-black/85 active:scale-[0.97] dark:bg-white dark:text-black dark:hover:bg-white/85"
                            >
                                {{
                                    isAuthenticated
                                        ? 'Open dashboard'
                                        : 'Get started free'
                                }}
                                <ArrowRight
                                    class="size-4 transition-transform duration-300 group-hover:translate-x-0.5"
                                />
                            </Link>
                            <a
                                href="#features"
                                @click.prevent="goTo('#features')"
                                class="group inline-flex h-12 items-center justify-center gap-2 rounded-full border border-black/15 px-6 text-sm font-medium transition-colors hover:border-black/40 hover:bg-black/[0.03] dark:border-white/20 dark:hover:border-white/45 dark:hover:bg-white/[0.05]"
                            >
                                See what's inside
                                <ArrowDown
                                    class="size-4 text-black/50 transition-transform duration-300 group-hover:translate-y-0.5 dark:text-white/50"
                                />
                            </a>
                        </div>

                        <ul
                            class="animate-fade-up stagger-4 mt-9 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px] font-medium text-black/55 dark:text-white/55"
                        >
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                Google or GitHub sign-in
                            </li>
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                Free to start
                            </li>
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                Private by default
                            </li>
                        </ul>
                    </div>

                    <!-- Product visual -->
                    <div
                        class="hero-visual relative mx-auto w-full max-w-[420px] lg:max-w-none"
                        aria-hidden="true"
                    >
                        <div
                            class="stage relative rounded-[2.25rem] border border-black/10 bg-black/[0.03] p-4 select-none sm:rounded-[2.75rem] sm:p-8 dark:border-white/10 dark:bg-white/[0.04]"
                        >
                            <div
                                class="stage-dots pointer-events-none absolute inset-0 rounded-[inherit]"
                            ></div>

                            <div class="hero-device-tilt relative z-10">
                                <div class="hero-device-float relative">
                                    <!-- Dashboard frame -->
                                    <div
                                        class="rounded-[1.9rem] border border-white/10 bg-[#050505] p-2 shadow-[0_40px_90px_-25px_rgba(0,0,0,0.55)] dark:border-white/15 dark:shadow-[0_40px_90px_-25px_rgba(255,255,255,0.14)]"
                                    >
                                        <div
                                            class="overflow-hidden rounded-[1.4rem] bg-[#0a0a0a] text-white ring-1 ring-white/10"
                                        >
                                            <!-- Window chrome -->
                                            <div
                                                class="flex items-center justify-between border-b border-white/10 px-4 py-3 sm:px-5"
                                            >
                                                <div
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="size-2 rounded-full bg-white/15"
                                                    ></span>
                                                    <span
                                                        class="size-2 rounded-full bg-white/15"
                                                    ></span>
                                                    <span
                                                        class="size-2 rounded-full bg-white/30"
                                                    ></span>
                                                </div>
                                                <span
                                                    class="rounded-full border border-white/10 px-3 py-1 text-[10px] font-medium text-white/60"
                                                >
                                                    Overview
                                                </span>
                                                <span
                                                    class="text-[10px] font-medium text-white/40"
                                                >
                                                    March
                                                </span>
                                            </div>

                                            <div class="space-y-5 p-4 sm:p-5">
                                                <!-- Balance -->
                                                <div>
                                                    <p
                                                        class="text-[10px] font-medium text-white/50"
                                                    >
                                                        Net worth
                                                    </p>
                                                    <p
                                                        class="mt-1 text-[clamp(1.9rem,4vw,2.6rem)] leading-none font-semibold tracking-[-0.035em] tabular-nums"
                                                    >
                                                        ₱245,600
                                                    </p>
                                                    <p
                                                        class="mt-2 inline-flex items-center gap-1 text-[11px] font-medium text-white/65"
                                                    >
                                                        <ArrowUpRight
                                                            class="size-3.5"
                                                        />
                                                        +₱12,400 this month
                                                    </p>
                                                </div>

                                                <!-- Sparkline -->
                                                <div>
                                                    <svg
                                                        viewBox="0 0 320 88"
                                                        fill="none"
                                                        preserveAspectRatio="none"
                                                        class="h-20 w-full"
                                                    >
                                                        <defs>
                                                            <linearGradient
                                                                id="welcomeSparkFill"
                                                                x1="0"
                                                                y1="0"
                                                                x2="0"
                                                                y2="1"
                                                            >
                                                                <stop
                                                                    offset="0%"
                                                                    stop-color="#ffffff"
                                                                    stop-opacity="0.22"
                                                                />
                                                                <stop
                                                                    offset="100%"
                                                                    stop-color="#ffffff"
                                                                    stop-opacity="0"
                                                                />
                                                            </linearGradient>
                                                        </defs>
                                                        <line
                                                            x1="0"
                                                            y1="30"
                                                            x2="320"
                                                            y2="30"
                                                            stroke="#ffffff"
                                                            stroke-opacity="0.07"
                                                        />
                                                        <line
                                                            x1="0"
                                                            y1="58"
                                                            x2="320"
                                                            y2="58"
                                                            stroke="#ffffff"
                                                            stroke-opacity="0.07"
                                                        />
                                                        <path
                                                            d="M0 68 C 18 64 28 52 46 56 C 64 60 74 68 92 58 C 110 48 122 34 142 38 C 162 42 172 54 190 48 C 208 42 220 22 240 24 C 258 26 268 14 284 10 C 294 8 302 10 310 8 L310 88 L0 88 Z"
                                                            fill="url(#welcomeSparkFill)"
                                                        />
                                                        <path
                                                            data-draw-line
                                                            d="M0 68 C 18 64 28 52 46 56 C 64 60 74 68 92 58 C 110 48 122 34 142 38 C 162 42 172 54 190 48 C 208 42 220 22 240 24 C 258 26 268 14 284 10 C 294 8 302 10 310 8"
                                                            stroke="#ffffff"
                                                            stroke-width="2"
                                                            stroke-linecap="round"
                                                            vector-effect="non-scaling-stroke"
                                                        />
                                                        <circle
                                                            cx="310"
                                                            cy="8"
                                                            r="7"
                                                            fill="#ffffff"
                                                            fill-opacity="0.18"
                                                        />
                                                        <circle
                                                            cx="310"
                                                            cy="8"
                                                            r="3.5"
                                                            fill="#ffffff"
                                                        />
                                                    </svg>
                                                    <div
                                                        class="mt-2 flex justify-between text-[10px] font-medium text-white/35"
                                                    >
                                                        <span>Oct</span>
                                                        <span>Nov</span>
                                                        <span>Dec</span>
                                                        <span>Jan</span>
                                                        <span>Feb</span>
                                                        <span>Mar</span>
                                                    </div>
                                                </div>

                                                <!-- Mini cards -->
                                                <div
                                                    class="grid grid-cols-2 gap-2.5"
                                                >
                                                    <div
                                                        class="rounded-2xl border border-white/10 bg-white/[0.04] p-3.5"
                                                    >
                                                        <div
                                                            class="flex items-center justify-between"
                                                        >
                                                            <span
                                                                class="text-[10px] font-medium text-white/50"
                                                            >
                                                                Monthly budget
                                                            </span>
                                                            <span
                                                                class="text-[10px] font-semibold text-white/80"
                                                            >
                                                                65%
                                                            </span>
                                                        </div>
                                                        <div
                                                            class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10"
                                                        >
                                                            <div
                                                                class="h-full w-[65%] rounded-full bg-white"
                                                            ></div>
                                                        </div>
                                                        <div
                                                            class="mt-2 flex justify-between text-[10px] font-medium text-white/45 tabular-nums"
                                                        >
                                                            <span>₱13,000</span>
                                                            <span>₱20,000</span>
                                                        </div>
                                                    </div>

                                                    <div
                                                        class="rounded-2xl border border-white/10 bg-white/[0.04] p-3.5"
                                                    >
                                                        <p
                                                            class="text-[10px] font-medium text-white/50"
                                                        >
                                                            Wallets
                                                        </p>
                                                        <div
                                                            class="mt-2.5 space-y-1.5 text-[10.5px]"
                                                        >
                                                            <div
                                                                class="flex justify-between gap-2"
                                                            >
                                                                <span
                                                                    class="text-white/55"
                                                                    >Bank</span
                                                                >
                                                                <span
                                                                    class="font-medium tabular-nums"
                                                                    >₱182,400</span
                                                                >
                                                            </div>
                                                            <div
                                                                class="flex justify-between gap-2"
                                                            >
                                                                <span
                                                                    class="text-white/55"
                                                                    >E-wallet</span
                                                                >
                                                                <span
                                                                    class="font-medium tabular-nums"
                                                                    >₱55,000</span
                                                                >
                                                            </div>
                                                            <div
                                                                class="flex justify-between gap-2"
                                                            >
                                                                <span
                                                                    class="text-white/55"
                                                                    >Cash</span
                                                                >
                                                                <span
                                                                    class="font-medium tabular-nums"
                                                                    >₱8,200</span
                                                                >
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Recent activity -->
                                                <div class="space-y-2">
                                                    <div
                                                        class="flex items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-2.5"
                                                    >
                                                        <div
                                                            class="flex min-w-0 items-center gap-2.5"
                                                        >
                                                            <span
                                                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-white/10 text-[9px] font-semibold"
                                                            >
                                                                CD
                                                            </span>
                                                            <div
                                                                class="min-w-0"
                                                            >
                                                                <p
                                                                    class="truncate text-[11px] font-medium"
                                                                >
                                                                    Coffee &amp;
                                                                    dining
                                                                </p>
                                                                <p
                                                                    class="text-[9.5px] text-white/40"
                                                                >
                                                                    Today
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <p
                                                            class="text-[11px] font-semibold tabular-nums"
                                                        >
                                                            -₱850.00
                                                        </p>
                                                    </div>

                                                    <div
                                                        class="flex items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-2.5"
                                                    >
                                                        <div
                                                            class="flex min-w-0 items-center gap-2.5"
                                                        >
                                                            <span
                                                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-white/10 text-[9px] font-semibold"
                                                            >
                                                                SA
                                                            </span>
                                                            <div
                                                                class="min-w-0"
                                                            >
                                                                <p
                                                                    class="truncate text-[11px] font-medium"
                                                                >
                                                                    Salary
                                                                </p>
                                                                <p
                                                                    class="text-[9.5px] text-white/40"
                                                                >
                                                                    Mar 15
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <p
                                                            class="text-[11px] font-semibold tabular-nums"
                                                        >
                                                            +₱45,000.00
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Floating paper card -->
                                    <div
                                        class="absolute -bottom-14 -left-6 hidden w-48 rounded-2xl border border-black/10 bg-white p-4 text-black shadow-[0_24px_50px_-18px_rgba(0,0,0,0.35)] sm:block lg:-left-12 dark:border-white/20 dark:bg-white dark:text-black"
                                    >
                                        <div
                                            class="flex items-center justify-between gap-2"
                                        >
                                            <span
                                                class="inline-flex items-center gap-1.5 text-[10px] font-semibold text-black/55"
                                            >
                                                <Target class="size-3.5" />
                                                Emergency fund
                                            </span>
                                            <span
                                                class="text-[10px] font-semibold tabular-nums"
                                            >
                                                72%
                                            </span>
                                        </div>
                                        <div
                                            class="mt-3 h-1.5 overflow-hidden rounded-full bg-black/10"
                                        >
                                            <div
                                                class="h-full w-[72%] rounded-full bg-black"
                                            ></div>
                                        </div>
                                        <div
                                            class="mt-2 flex justify-between text-[10px] font-medium text-black/55 tabular-nums"
                                        >
                                            <span>₱72,000</span>
                                            <span>₱100,000</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ MARQUEE ============ -->
            <section
                aria-hidden="true"
                class="marquee relative overflow-hidden border-y border-black/10 py-4 select-none dark:border-white/10"
            >
                <div
                    class="marquee-track flex w-max items-center whitespace-nowrap"
                >
                    <template v-for="pass in 2" :key="pass">
                        <span
                            v-for="item in marqueeItems"
                            :key="`${pass}-${item.label}`"
                            class="mx-5 inline-flex items-center gap-10 text-xl font-medium tracking-[-0.02em] text-black/70 sm:text-2xl dark:text-white/70"
                            :class="{
                                'font-editorial !font-normal italic':
                                    item.editorial,
                            }"
                        >
                            {{ item.label }}
                            <span
                                class="size-1.5 rounded-full bg-black/25 dark:bg-white/25"
                            ></span>
                        </span>
                    </template>
                </div>
            </section>

            <!-- ============ FEATURES ============ -->
            <section id="features" class="scroll-mt-20 py-24 sm:py-32">
                <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <div
                        data-reveal
                        class="grid gap-6 md:grid-cols-[1.15fr_0.85fr] md:items-end"
                    >
                        <div>
                            <p
                                class="flex items-center gap-3 text-sm font-medium text-black/55 dark:text-white/55"
                            >
                                <span
                                    class="h-px w-8 bg-black/30 dark:bg-white/30"
                                ></span>
                                Features
                            </p>
                            <h2
                                class="mt-5 max-w-2xl text-[clamp(2.25rem,5vw,4rem)] leading-[1.02] font-semibold tracking-[-0.04em]"
                            >
                                Everything you need.<br />
                                <em
                                    class="font-editorial text-[1.06em] leading-[0.9] font-normal tracking-[-0.01em]"
                                >
                                    Nothing you don't.
                                </em>
                            </h2>
                        </div>
                        <p
                            class="max-w-sm text-base leading-relaxed text-black/55 md:justify-self-end dark:text-white/55"
                        >
                            From the first peso you log to your long-term goals,
                            the basics are all here.
                        </p>
                    </div>

                    <div
                        class="mt-14 grid gap-4 sm:gap-5 md:grid-cols-2 lg:grid-cols-12"
                    >
                        <!-- Tile: Overview -->
                        <article
                            data-reveal
                            class="group relative flex flex-col rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-[transform,border-color,background-color] duration-300 hover:-translate-y-1 hover:border-black/25 hover:bg-black/[0.04] sm:p-8 md:col-span-2 lg:col-span-7 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25 dark:hover:bg-white/[0.06]"
                        >
                            <div class="flex items-start justify-between">
                                <span
                                    class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                                >
                                    <LayoutDashboard class="size-5" />
                                </span>
                                <span
                                    class="flex size-9 items-center justify-center rounded-full border border-black/10 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:border-white/15"
                                >
                                    <ArrowUpRight class="size-4" />
                                </span>
                            </div>

                            <h3
                                class="mt-6 text-2xl font-semibold tracking-[-0.025em] sm:text-[1.7rem]"
                            >
                                One clear overview
                            </h3>
                            <p
                                class="mt-2.5 max-w-md text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                See your balance, spending and savings at a
                                glance. No clutter, no noise.
                            </p>

                            <!-- Visual -->
                            <div
                                class="mt-8 grid items-end gap-6 rounded-2xl bg-black p-5 text-white sm:grid-cols-[0.85fr_1.15fr] sm:p-6 dark:bg-white dark:text-black"
                            >
                                <div>
                                    <p
                                        class="text-[11px] font-medium text-white/50 dark:text-black/55"
                                    >
                                        Net worth
                                    </p>
                                    <p
                                        class="mt-1.5 text-3xl leading-none font-semibold tracking-[-0.03em] tabular-nums sm:text-[2.1rem]"
                                    >
                                        ₱245,600
                                    </p>
                                    <p
                                        class="mt-2.5 inline-flex items-center gap-1 text-xs font-medium text-white/65 dark:text-black/65"
                                    >
                                        <ArrowUpRight class="size-3.5" />
                                        +₱12,400 this month
                                    </p>
                                </div>

                                <div>
                                    <div class="flex h-28 items-end gap-2">
                                        <div
                                            v-for="(bar, index) in spendingBars"
                                            :key="bar.month"
                                            data-grow-bar
                                            class="flex-1 rounded-full"
                                            :class="
                                                index ===
                                                spendingBars.length - 1
                                                    ? 'bg-white dark:bg-black'
                                                    : index ===
                                                        spendingBars.length - 2
                                                      ? 'bg-white/45 dark:bg-black/45'
                                                      : 'bg-white/20 dark:bg-black/20'
                                            "
                                            :style="{
                                                height: `${bar.height}%`,
                                            }"
                                        ></div>
                                    </div>
                                    <div
                                        class="mt-2 flex justify-between text-[10px] font-medium text-white/35 dark:text-black/45"
                                    >
                                        <span
                                            v-for="bar in spendingBars"
                                            :key="bar.month"
                                            >{{ bar.month }}</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </article>

                        <!-- Tile: Expenses -->
                        <article
                            data-reveal
                            data-reveal-delay="0.06"
                            class="group relative flex flex-col rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-[transform,border-color,background-color] duration-300 hover:-translate-y-1 hover:border-black/25 hover:bg-black/[0.04] sm:p-8 md:col-span-2 lg:col-span-5 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25 dark:hover:bg-white/[0.06]"
                        >
                            <div class="flex items-start justify-between">
                                <span
                                    class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                                >
                                    <Receipt class="size-5" />
                                </span>
                                <span
                                    class="flex size-9 items-center justify-center rounded-full border border-black/10 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:border-white/15"
                                >
                                    <ArrowUpRight class="size-4" />
                                </span>
                            </div>

                            <h3
                                class="mt-6 text-2xl font-semibold tracking-[-0.025em] sm:text-[1.7rem]"
                            >
                                Expense tracking
                            </h3>
                            <p
                                class="mt-2.5 max-w-md text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                Log spending in seconds. Attach receipts and
                                keep every transaction in order.
                            </p>

                            <div class="mt-8 space-y-2.5">
                                <div
                                    class="flex items-center gap-3 rounded-2xl border border-black/10 bg-white px-4 py-3 dark:border-white/10 dark:bg-black"
                                >
                                    <span
                                        class="flex size-9 shrink-0 items-center justify-center rounded-full border border-black/10 dark:border-white/15"
                                    >
                                        <Coffee class="size-4" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">
                                            Coffee &amp; dining
                                        </p>
                                        <p
                                            class="text-xs text-black/50 dark:text-white/50"
                                        >
                                            Today
                                        </p>
                                    </div>
                                    <p
                                        class="text-sm font-semibold tabular-nums"
                                    >
                                        -₱850.00
                                    </p>
                                </div>

                                <div
                                    class="flex items-center gap-3 rounded-2xl border border-black/10 bg-white px-4 py-3 dark:border-white/10 dark:bg-black"
                                >
                                    <span
                                        class="flex size-9 shrink-0 items-center justify-center rounded-full border border-black/10 dark:border-white/15"
                                    >
                                        <ShoppingBasket class="size-4" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">
                                            Groceries
                                        </p>
                                        <p
                                            class="text-xs text-black/50 dark:text-white/50"
                                        >
                                            Yesterday
                                        </p>
                                    </div>
                                    <p
                                        class="text-sm font-semibold tabular-nums"
                                    >
                                        -₱2,340.00
                                    </p>
                                </div>

                                <div
                                    class="flex items-center gap-3 rounded-2xl border border-black/10 bg-white px-4 py-3 dark:border-white/10 dark:bg-black"
                                >
                                    <span
                                        class="flex size-9 shrink-0 items-center justify-center rounded-full border border-black/10 dark:border-white/15"
                                    >
                                        <Banknote class="size-4" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">
                                            Salary
                                        </p>
                                        <p
                                            class="text-xs text-black/50 dark:text-white/50"
                                        >
                                            Mar 15
                                        </p>
                                    </div>
                                    <p
                                        class="text-sm font-semibold tabular-nums"
                                    >
                                        +₱45,000.00
                                    </p>
                                </div>
                            </div>
                        </article>

                        <!-- Tile: Budgets -->
                        <article
                            data-reveal
                            class="group relative flex flex-col rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-[transform,border-color,background-color] duration-300 hover:-translate-y-1 hover:border-black/25 hover:bg-black/[0.04] sm:p-8 lg:col-span-4 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25 dark:hover:bg-white/[0.06]"
                        >
                            <div class="flex items-start justify-between">
                                <span
                                    class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                                >
                                    <PiggyBank class="size-5" />
                                </span>
                                <span
                                    class="flex size-9 items-center justify-center rounded-full border border-black/10 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:border-white/15"
                                >
                                    <ArrowUpRight class="size-4" />
                                </span>
                            </div>

                            <h3
                                class="mt-6 text-2xl font-semibold tracking-[-0.025em] sm:text-[1.7rem]"
                            >
                                Budgets that help
                            </h3>
                            <p
                                class="mt-2.5 max-w-md text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                Set a monthly limit and watch your progress.
                                Know what is safe to spend today.
                            </p>

                            <div
                                class="mt-8 flex items-center gap-5 rounded-2xl border border-black/10 bg-white p-5 dark:border-white/10 dark:bg-black"
                            >
                                <div class="relative size-24 shrink-0">
                                    <svg
                                        viewBox="0 0 88 88"
                                        class="size-full -rotate-90"
                                    >
                                        <circle
                                            cx="44"
                                            cy="44"
                                            r="36"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="8"
                                            class="text-black/10 dark:text-white/15"
                                        />
                                        <circle
                                            data-ring-progress
                                            cx="44"
                                            cy="44"
                                            r="36"
                                            pathLength="100"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="8"
                                            stroke-linecap="round"
                                            stroke-dasharray="100"
                                            stroke-dashoffset="35"
                                            class="text-black dark:text-white"
                                        />
                                    </svg>
                                    <div
                                        class="absolute inset-0 flex flex-col items-center justify-center"
                                    >
                                        <span
                                            class="text-lg font-semibold tracking-[-0.02em] tabular-nums"
                                        >
                                            65%
                                        </span>
                                        <span
                                            class="text-[10px] font-medium text-black/45 dark:text-white/45"
                                        >
                                            used
                                        </span>
                                    </div>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p
                                        class="text-[11px] font-medium text-black/50 dark:text-white/50"
                                    >
                                        Monthly budget
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-semibold tabular-nums"
                                    >
                                        ₱13,000
                                        <span
                                            class="font-medium text-black/45 dark:text-white/45"
                                        >
                                            of ₱20,000
                                        </span>
                                    </p>
                                    <p
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-full border border-black/10 px-2.5 py-1 text-[11px] font-medium text-black/60 dark:border-white/15 dark:text-white/60"
                                    >
                                        ₱7,000 left
                                    </p>
                                </div>
                            </div>
                        </article>

                        <!-- Tile: Goals & bills -->
                        <article
                            data-reveal
                            data-reveal-delay="0.06"
                            class="group relative flex flex-col rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-[transform,border-color,background-color] duration-300 hover:-translate-y-1 hover:border-black/25 hover:bg-black/[0.04] sm:p-8 lg:col-span-4 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25 dark:hover:bg-white/[0.06]"
                        >
                            <div class="flex items-start justify-between">
                                <span
                                    class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                                >
                                    <Target class="size-5" />
                                </span>
                                <span
                                    class="flex size-9 items-center justify-center rounded-full border border-black/10 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:border-white/15"
                                >
                                    <ArrowUpRight class="size-4" />
                                </span>
                            </div>

                            <h3
                                class="mt-6 text-2xl font-semibold tracking-[-0.025em] sm:text-[1.7rem]"
                            >
                                Goals and bills
                            </h3>
                            <p
                                class="mt-2.5 max-w-md text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                Plan for what matters. Track savings goals and
                                upcoming bills in one place.
                            </p>

                            <div class="mt-8 space-y-2.5">
                                <div
                                    class="rounded-2xl border border-black/10 bg-white p-4 dark:border-white/10 dark:bg-black"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3"
                                    >
                                        <p class="text-sm font-medium">
                                            Emergency fund
                                        </p>
                                        <span
                                            class="text-xs font-semibold tabular-nums"
                                        >
                                            72%
                                        </span>
                                    </div>
                                    <div
                                        class="mt-3 h-1.5 overflow-hidden rounded-full bg-black/10 dark:bg-white/15"
                                    >
                                        <div
                                            data-grow-bar-x
                                            class="h-full w-[72%] rounded-full bg-black dark:bg-white"
                                        ></div>
                                    </div>
                                    <div
                                        class="mt-2 flex justify-between text-xs font-medium text-black/50 tabular-nums dark:text-white/50"
                                    >
                                        <span>₱72,000</span>
                                        <span>₱100,000</span>
                                    </div>
                                </div>

                                <div
                                    class="flex items-center justify-between gap-3 rounded-2xl border border-black/10 bg-white px-4 py-3.5 dark:border-white/10 dark:bg-black"
                                >
                                    <div>
                                        <p class="text-sm font-medium">Rent</p>
                                        <p
                                            class="text-xs text-black/50 dark:text-white/50"
                                        >
                                            Due in 4 days
                                        </p>
                                    </div>
                                    <p
                                        class="text-sm font-semibold tabular-nums"
                                    >
                                        ₱12,000
                                    </p>
                                </div>
                            </div>
                        </article>

                        <!-- Tile: Reports -->
                        <article
                            data-reveal
                            data-reveal-delay="0.12"
                            class="group relative flex flex-col rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-[transform,border-color,background-color] duration-300 hover:-translate-y-1 hover:border-black/25 hover:bg-black/[0.04] sm:p-8 md:col-span-2 lg:col-span-4 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25 dark:hover:bg-white/[0.06]"
                        >
                            <div class="flex items-start justify-between">
                                <span
                                    class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                                >
                                    <BarChart3 class="size-5" />
                                </span>
                                <span
                                    class="flex size-9 items-center justify-center rounded-full border border-black/10 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:border-white/15"
                                >
                                    <ArrowUpRight class="size-4" />
                                </span>
                            </div>

                            <h3
                                class="mt-6 text-2xl font-semibold tracking-[-0.025em] sm:text-[1.7rem]"
                            >
                                Simple reports
                            </h3>
                            <p
                                class="mt-2.5 max-w-md text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                Clear charts show where your money goes. Export
                                your data to CSV anytime.
                            </p>

                            <div
                                class="mt-8 space-y-4 rounded-2xl border border-black/10 bg-white p-5 dark:border-white/10 dark:bg-black"
                            >
                                <div
                                    v-for="category in reportCategories"
                                    :key="category.label"
                                >
                                    <div
                                        class="flex items-baseline justify-between gap-3 text-sm"
                                    >
                                        <span class="font-medium">
                                            {{ category.label }}
                                        </span>
                                        <span
                                            class="text-xs font-medium text-black/50 tabular-nums dark:text-white/50"
                                        >
                                            {{ category.amount }}
                                        </span>
                                    </div>
                                    <div
                                        class="mt-2 h-1.5 overflow-hidden rounded-full bg-black/10 dark:bg-white/15"
                                    >
                                        <div
                                            data-grow-bar-x
                                            class="h-full rounded-full bg-black dark:bg-white"
                                            :style="{
                                                width: `${category.percent}%`,
                                            }"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                        </article>

                        <!-- Tile: Privacy -->
                        <article
                            data-reveal
                            class="relative overflow-hidden rounded-[1.75rem] bg-black p-8 text-white sm:p-12 md:col-span-2 lg:col-span-12 dark:bg-white dark:text-black"
                        >
                            <ShieldCheck
                                aria-hidden="true"
                                class="pointer-events-none absolute -right-10 -bottom-12 size-72 -rotate-[8deg] opacity-[0.07]"
                                :stroke-width="1"
                            />

                            <div
                                class="relative grid gap-8 md:grid-cols-[1.05fr_0.95fr] md:items-end"
                            >
                                <div>
                                    <span
                                        class="flex size-11 items-center justify-center rounded-2xl border border-white/15 dark:border-black/15"
                                    >
                                        <ShieldCheck class="size-5" />
                                    </span>
                                    <h3
                                        class="mt-6 text-[clamp(2rem,4vw,3.25rem)] leading-[1] font-semibold tracking-[-0.04em]"
                                    >
                                        Private
                                        <em
                                            class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em]"
                                        >
                                            by default.
                                        </em>
                                    </h3>
                                </div>

                                <div>
                                    <p
                                        class="max-w-md text-base leading-relaxed text-white/65 dark:text-black/65"
                                    >
                                        Your numbers are yours. No ads, no data
                                        selling, no hidden tracking.
                                    </p>
                                    <ul
                                        class="mt-6 space-y-3 text-sm font-medium"
                                    >
                                        <li class="flex items-center gap-3">
                                            <span
                                                class="flex size-6 items-center justify-center rounded-full border border-white/20 dark:border-black/20"
                                            >
                                                <Check
                                                    class="size-3"
                                                    :stroke-width="2.5"
                                                />
                                            </span>
                                            Google or GitHub sign-in
                                        </li>
                                        <li class="flex items-center gap-3">
                                            <span
                                                class="flex size-6 items-center justify-center rounded-full border border-white/20 dark:border-black/20"
                                            >
                                                <Check
                                                    class="size-3"
                                                    :stroke-width="2.5"
                                                />
                                            </span>
                                            No ads or tracking
                                        </li>
                                        <li class="flex items-center gap-3">
                                            <span
                                                class="flex size-6 items-center justify-center rounded-full border border-white/20 dark:border-black/20"
                                            >
                                                <Check
                                                    class="size-3"
                                                    :stroke-width="2.5"
                                                />
                                            </span>
                                            Export your data anytime
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- ============ HOW IT WORKS ============ -->
            <section
                id="how-it-works"
                class="scroll-mt-20 bg-black py-24 text-white sm:py-32 dark:bg-white dark:text-black"
            >
                <div
                    class="mx-auto grid w-full max-w-6xl gap-12 px-5 sm:px-8 lg:grid-cols-[0.85fr_1.15fr] lg:gap-20"
                >
                    <div data-reveal class="lg:sticky lg:top-28 lg:self-start">
                        <p
                            class="flex items-center gap-3 text-sm font-medium text-white/55 dark:text-black/55"
                        >
                            <span
                                class="h-px w-8 bg-white/30 dark:bg-black/30"
                            ></span>
                            How it works
                        </p>
                        <h2
                            class="mt-5 text-[clamp(2.25rem,4.5vw,3.75rem)] leading-[1] font-semibold tracking-[-0.04em] text-balance"
                        >
                            Start in
                            <em
                                class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em]"
                            >
                                three
                            </em>
                            easy steps.
                        </h2>
                        <p
                            class="mt-5 max-w-sm text-base leading-relaxed text-white/60 dark:text-black/60"
                        >
                            No long forms. No complicated setup. Just a short
                            chat to get you going.
                        </p>
                    </div>

                    <ol
                        class="divide-y divide-white/15 border-y border-white/15 dark:divide-black/15 dark:border-black/15"
                    >
                        <li
                            v-for="(step, index) in steps"
                            :key="step.number"
                            data-reveal
                            :data-reveal-delay="index * 0.06"
                            class="group grid gap-4 py-8 sm:grid-cols-[auto_1fr] sm:gap-8 sm:py-10"
                        >
                            <span
                                class="font-editorial text-5xl leading-none text-white/35 italic transition-colors duration-300 group-hover:text-white sm:text-6xl dark:text-black/35 dark:group-hover:text-black"
                            >
                                {{ step.number }}
                            </span>
                            <div>
                                <h3
                                    class="text-2xl font-semibold tracking-[-0.02em] sm:text-3xl"
                                >
                                    {{ step.title }}
                                </h3>
                                <p
                                    class="mt-2.5 max-w-md text-base leading-relaxed text-white/60 dark:text-black/60"
                                >
                                    {{ step.description }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- ============ CTA ============ -->
            <section class="py-24 sm:py-36">
                <div
                    data-reveal
                    class="mx-auto flex w-full max-w-4xl flex-col items-center px-5 text-center sm:px-8"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-2xl bg-black text-white dark:bg-white dark:text-black"
                    >
                        <ArrowUpRight class="size-6" :stroke-width="2.5" />
                    </span>

                    <h2
                        class="mx-auto mt-8 max-w-3xl text-[clamp(2.5rem,6vw,4.75rem)] leading-[0.98] font-semibold tracking-[-0.045em] text-balance"
                    >
                        Ready to see your
                        <em
                            class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em]"
                        >
                            full picture?
                        </em>
                    </h2>

                    <p
                        class="mx-auto mt-6 max-w-md text-base leading-relaxed text-black/60 sm:text-lg dark:text-white/60"
                    >
                        Sign in with Google or GitHub, answer a few quick
                        questions, and your dashboard is ready.
                    </p>

                    <div class="mt-9">
                        <Link
                            :href="isAuthenticated ? dashboard() : login()"
                            class="group inline-flex h-13 items-center justify-center gap-2 rounded-full bg-black px-8 text-base font-medium text-white transition-all hover:bg-black/85 active:scale-[0.97] dark:bg-white dark:text-black dark:hover:bg-white/85"
                        >
                            {{
                                isAuthenticated
                                    ? 'Open dashboard'
                                    : 'Get started free'
                            }}
                            <ArrowRight
                                class="size-4 transition-transform duration-300 group-hover:translate-x-0.5"
                            />
                        </Link>
                    </div>

                    <p
                        class="mt-4 text-xs font-medium text-black/50 dark:text-white/50"
                    >
                        Free to start · No credit card needed
                    </p>
                </div>
            </section>
        </main>

        <!-- ============ FOOTER ============ -->
        <footer class="border-t border-black/10 dark:border-white/10">
            <div class="mx-auto w-full max-w-6xl px-5 py-14 sm:px-8">
                <div class="grid gap-10 md:grid-cols-[1.4fr_1fr_1fr]">
                    <div class="max-w-xs">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-[11px] bg-black text-white dark:bg-white dark:text-black"
                            >
                                <ArrowUpRight
                                    class="size-4"
                                    :stroke-width="2.5"
                                />
                            </span>
                            <span
                                class="text-[15px] font-semibold tracking-[-0.02em]"
                            >
                                Finance Tracker
                            </span>
                        </div>
                        <p
                            class="mt-4 text-sm leading-relaxed text-black/55 dark:text-white/55"
                        >
                            A calm, private personal finance dashboard. Know
                            where your money goes.
                        </p>
                    </div>

                    <nav aria-label="Explore">
                        <h2 class="font-editorial text-lg italic">Explore</h2>
                        <ul
                            class="mt-4 space-y-2.5 text-sm font-medium text-black/60 dark:text-white/60"
                        >
                            <li>
                                <a
                                    href="#features"
                                    @click.prevent="goTo('#features')"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Features</a
                                >
                            </li>
                            <li>
                                <a
                                    href="#how-it-works"
                                    @click.prevent="goTo('#how-it-works')"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >How it works</a
                                >
                            </li>
                            <li>
                                <Link
                                    :href="pricing()"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Pricing</Link
                                >
                            </li>
                        </ul>
                    </nav>

                    <nav aria-label="Legal">
                        <h2 class="font-editorial text-lg italic">Legal</h2>
                        <ul
                            class="mt-4 space-y-2.5 text-sm font-medium text-black/60 dark:text-white/60"
                        >
                            <li>
                                <Link
                                    href="/privacy"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Privacy policy</Link
                                >
                            </li>
                            <li>
                                <Link
                                    href="/terms"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Terms of service</Link
                                >
                            </li>
                            <li>
                                <Link
                                    :href="
                                        isAuthenticated ? dashboard() : login()
                                    "
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >{{
                                        isAuthenticated
                                            ? 'Dashboard'
                                            : 'Sign in'
                                    }}</Link
                                >
                            </li>
                        </ul>
                    </nav>
                </div>

                <div
                    class="mt-12 flex flex-col gap-4 border-t border-black/10 pt-6 text-xs font-medium text-black/50 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:text-white/50"
                >
                    <p>
                        &copy; {{ currentYear }} Finance Tracker. All rights
                        reserved.
                    </p>
                    <div class="flex items-center gap-5">
                        <span class="inline-flex items-center gap-1.5">
                            <Smartphone class="size-3.5" />
                            Mobile ready
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <ShieldCheck class="size-3.5" />
                            Privacy first
                        </span>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.welcome {
    --ring: #000000;
}

.dark .welcome {
    --ring: #ffffff;
}

.font-editorial {
    font-family: 'Instrument Serif', ui-serif, Georgia, serif;
}

/* Hero line reveal */
.line-mask {
    display: block;
    overflow: hidden;
    margin-right: -0.12em;
    margin-bottom: -0.12em;
    padding-right: 0.12em;
    padding-bottom: 0.12em;
}

.hero-line {
    display: inline-block;
    animation: heroLineRise 1.05s cubic-bezier(0.16, 1, 0.3, 1) both;
    will-change: transform;
}

@keyframes heroLineRise {
    from {
        transform: translateY(112%);
    }

    to {
        transform: translateY(0);
    }
}

/* Product visual */
.stage {
    perspective: 1800px;
}

.stage-dots {
    color: rgb(0 0 0 / 0.14);
    background-image: radial-gradient(currentColor 1px, transparent 1px);
    background-size: 22px 22px;
    -webkit-mask-image: radial-gradient(
        ellipse at center,
        black 28%,
        transparent 76%
    );
    mask-image: radial-gradient(ellipse at center, black 28%, transparent 76%);
}

.dark .stage-dots {
    color: rgb(255 255 255 / 0.16);
}

.hero-device-tilt {
    transform-style: preserve-3d;
}

@media (min-width: 1024px) {
    .hero-device-tilt {
        transform: rotateY(-12deg) rotateX(4deg);
    }
}

.hero-device-float {
    animation: deviceFloat 7s ease-in-out infinite alternate;
}

@keyframes deviceFloat {
    from {
        transform: translateY(-3px);
    }

    to {
        transform: translateY(5px);
    }
}

/* Marquee */
.marquee-track {
    animation: marquee 42s linear infinite;
}

.marquee:hover .marquee-track {
    animation-play-state: paused;
}

@keyframes marquee {
    from {
        transform: translate3d(0, 0, 0);
    }

    to {
        transform: translate3d(-50%, 0, 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .hero-line,
    .hero-device-float,
    .marquee-track {
        animation: none !important;
    }
}
</style>
