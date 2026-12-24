<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import {
    ArrowLeft,
    ArrowUp,
    ArrowUpRight,
    Check,
    ChevronDown,
    ExternalLink,
    FileText,
    Menu,
    Moon,
    ShieldCheck,
    Smartphone,
    Sun,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useScrollProgress } from '@/composables/useScrollProgress';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, home, login, pricing, privacy, terms } from '@/routes';
import { absoluteUrl } from '@/utils/url';

const { resolvedAppearance, updateAppearance } = useAppearance();
const { lenis } = useSmoothScroll();
const { scrollProgress, showBackToTop, scrollToTop } = useScrollProgress();
const page = usePage();

const appUrl = computed(() => (page.props.appUrl as string) || '');
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));
const isAuthenticated = computed(() => !!(page.props.auth as any)?.user);
const currentYear = new Date().getFullYear();

const ldWebsite = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'Finance Tracker',
        url: siteUrl.value,
    }),
);

const mobileMenuOpen = ref(false);
const tocOpen = ref(false);
const scrolled = ref(false);
const rootRef = ref<HTMLElement | null>(null);

const sections = [
    { id: 'acceptance', label: '1. Acceptance' },
    { id: 'description', label: '2. Description' },
    { id: 'accounts', label: '3. User Accounts' },
    { id: 'billing', label: '4. Billing' },
    { id: 'acceptable-use', label: '5. Acceptable Use' },
    { id: 'data-ownership', label: '6. Data Ownership' },
    { id: 'availability', label: '7. Availability' },
    { id: 'liability', label: '8. Liability' },
    { id: 'termination', label: '9. Termination' },
    { id: 'changes', label: '10. Changes' },
    { id: 'governing-law', label: '11. Governing Law' },
    { id: 'contact', label: '12. Contact' },
];

const activeSection = ref(sections[0]?.id ?? '');
const lastUpdated = 'April 15, 2026';

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

let animationContext: gsap.Context | null = null;
let spyFrame = 0;

const updateActiveSection = () => {
    const marker = window.scrollY + 140;
    let current = sections[0]?.id ?? '';

    for (const section of sections) {
        const element = document.getElementById(section.id);
        if (
            element &&
            element.getBoundingClientRect().top + window.scrollY <= marker
        ) {
            current = section.id;
        }
    }

    const atBottom =
        window.innerHeight + window.scrollY >=
        document.documentElement.scrollHeight - 2;

    activeSection.value = atBottom
        ? (sections[sections.length - 1]?.id ?? current)
        : current;
};

const handleSpyScroll = () => {
    if (spyFrame) {
        return;
    }

    spyFrame = window.requestAnimationFrame(() => {
        spyFrame = 0;
        updateActiveSection();
    });
};

const handleScroll = () => {
    scrolled.value = window.scrollY > 8;
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        mobileMenuOpen.value = false;
        tocOpen.value = false;
    }
};

const handleResize = () => {
    if (window.innerWidth >= 768) {
        mobileMenuOpen.value = false;
    }
};

const scrollToSection = (id: string) => {
    tocOpen.value = false;
    activeSection.value = id;

    const target = document.getElementById(id);
    if (!target) {
        return;
    }

    if (lenis.value && !prefersReducedMotion()) {
        lenis.value.start();
        lenis.value.scrollTo(target, { duration: 1.2 });
    } else {
        target.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            block: 'start',
        });
    }
};

const backToTop = () => {
    if (lenis.value && !prefersReducedMotion()) {
        lenis.value.scrollTo(0, { duration: 1.2 });
    } else {
        scrollToTop();
    }
};

watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';

    if (open) {
        lenis.value?.stop();
    } else {
        lenis.value?.start();
    }
});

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

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('scroll', handleSpyScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', handleResize);
    handleScroll();
    updateActiveSection();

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
    }, rootRef);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('scroll', handleSpyScroll);
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleResize);
    if (spyFrame) {
        window.cancelAnimationFrame(spyFrame);
    }
    animationContext?.revert();
    document.body.style.overflow = '';
});
</script>

<template>
    <Head title="Terms of Service — Finance Tracker">
        <meta
            name="description"
            content="Finance Tracker Terms of Service. Understand the terms governing your use of our financial tracking platform."
        />
        <link rel="canonical" :href="absoluteUrl('/terms', appUrl)" />

        <!-- Open Graph -->
        <meta
            property="og:title"
            content="Terms of Service — Finance Tracker"
        />
        <meta
            property="og:description"
            content="The terms governing your use of Finance Tracker's financial management platform."
        />
        <meta property="og:type" content="website" />
        <meta property="og:url" :content="absoluteUrl('/terms', appUrl)" />
        <meta
            property="og:image"
            :content="absoluteUrl('/apple-touch-icon.png', appUrl)"
        />
        <meta property="og:site_name" content="Finance Tracker" />
        <meta property="og:locale" content="en_US" />

        <!-- Twitter Card -->
        <meta name="twitter:card" content="summary" />
        <meta
            name="twitter:title"
            content="Terms of Service — Finance Tracker"
        />
        <meta
            name="twitter:description"
            content="Read the terms governing your use of Finance Tracker."
        />
        <meta
            name="twitter:image"
            :content="absoluteUrl('/apple-touch-icon.png', appUrl)"
        />

        <!-- JSON-LD -->
        <component :is="'script'" type="application/ld+json">
            {{ ldWebsite }}
        </component>
    </Head>

    <div
        ref="rootRef"
        class="legal-page min-h-screen overflow-x-hidden bg-white text-black selection:bg-black selection:text-white dark:bg-black dark:text-white dark:selection:bg-white dark:selection:text-black"
    >
        <a
            href="#main"
            class="sr-only z-[60] rounded-full bg-black px-5 py-3 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:top-4 focus:left-4 dark:bg-white dark:text-black"
        >
            Skip to content
        </a>

        <!-- ============ READING PROGRESS BAR ============ -->
        <div
            class="fixed inset-x-0 top-0 z-[60] h-0.5 bg-black/10 dark:bg-white/10"
            aria-hidden="true"
        >
            <div
                class="h-full bg-black transition-[width] duration-150 ease-out dark:bg-white"
                :style="{ width: scrollProgress + '%' }"
            ></div>
        </div>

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
                    <Link
                        :href="home()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Home
                    </Link>
                    <Link
                        :href="pricing()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Pricing
                    </Link>
                    <Link
                        :href="privacy()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Privacy
                    </Link>
                    <Link
                        :href="terms()"
                        aria-current="page"
                        class="rounded-full bg-black/[0.06] px-4 py-2 text-sm font-medium text-black transition-colors dark:bg-white/[0.1] dark:text-white"
                    >
                        Terms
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
                            <Link
                                :href="home()"
                                @click="mobileMenuOpen = false"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Home
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </Link>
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
                            <Link
                                :href="privacy()"
                                @click="mobileMenuOpen = false"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Privacy
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </Link>
                            <Link
                                :href="terms()"
                                @click="mobileMenuOpen = false"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Terms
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
                class="relative overflow-hidden pt-28 pb-14 sm:pt-36 sm:pb-20 lg:pt-40 lg:pb-24"
            >
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute top-24 right-[-3rem] hidden font-editorial text-[28rem] leading-[0.65] text-black/[0.035] italic select-none lg:block dark:text-white/[0.05]"
                >
                    &sect;
                </span>

                <div
                    class="relative z-10 mx-auto w-full max-w-6xl px-5 sm:px-8"
                >
                    <div
                        class="grid gap-10 lg:grid-cols-[1.05fr_0.95fr] lg:items-end lg:gap-14"
                    >
                        <div>
                            <p
                                class="animate-fade-up flex items-center gap-3 text-sm font-medium text-black/55 dark:text-white/55"
                            >
                                <span
                                    class="h-px w-8 bg-black/30 dark:bg-white/30"
                                ></span>
                                Clear, plain terms
                            </p>

                            <h1
                                class="mt-6 text-[clamp(2.75rem,6.4vw,5.25rem)] leading-[0.94] font-semibold tracking-[-0.045em]"
                            >
                                <span class="line-mask">
                                    <span class="hero-line">Terms of</span>
                                </span>
                                <span class="line-mask">
                                    <span
                                        class="hero-line"
                                        style="animation-delay: 0.1s"
                                    >
                                        <em
                                            class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em] italic"
                                        >
                                            Service.
                                        </em>
                                    </span>
                                </span>
                            </h1>

                            <p
                                class="animate-fade-up stagger-2 mt-7 text-sm font-medium text-black/50 dark:text-white/50"
                            >
                                Last updated: {{ lastUpdated }}
                            </p>
                        </div>

                        <div class="animate-fade-up stagger-3">
                            <p
                                class="text-lg leading-relaxed text-black/65 sm:text-xl sm:leading-relaxed dark:text-white/65"
                            >
                                By using Finance Tracker, you agree to these
                                terms. Please read them carefully. If you do not
                                agree, please do not use the service.
                            </p>
                            <ul
                                class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium text-black/55 dark:text-white/55"
                            >
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    Free, Pro &amp; Enterprise plans
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    You own your data
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    Governed by Philippine law
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ STICKY TABLE OF CONTENTS (mobile) ============ -->
            <div
                class="sticky top-16 z-40 border-y border-black/10 bg-white/90 backdrop-blur-xl lg:hidden dark:border-white/10 dark:bg-black/90"
            >
                <button
                    type="button"
                    @click="tocOpen = !tocOpen"
                    class="flex w-full items-center justify-between px-5 py-3 text-sm font-medium sm:px-8"
                    :aria-expanded="tocOpen"
                    aria-controls="mobile-toc"
                >
                    <span class="flex items-center gap-2">
                        <FileText class="size-4" />
                        Jump to section
                    </span>
                    <ChevronDown
                        class="size-4 transition-transform duration-200"
                        :class="tocOpen ? 'rotate-180' : ''"
                    />
                </button>
                <Transition
                    enter-active-class="overflow-hidden transition-all duration-300 ease-out"
                    enter-from-class="max-h-0 opacity-0"
                    enter-to-class="max-h-[28rem] opacity-100"
                    leave-active-class="overflow-hidden transition-all duration-200 ease-in"
                    leave-from-class="max-h-[28rem] opacity-100"
                    leave-to-class="max-h-0 opacity-0"
                >
                    <div
                        v-if="tocOpen"
                        id="mobile-toc"
                        class="border-t border-black/10 dark:border-white/10"
                    >
                        <nav
                            aria-label="Sections"
                            class="max-h-80 overflow-y-auto px-3 py-3 sm:px-6"
                        >
                            <button
                                v-for="section in sections"
                                :key="section.id"
                                type="button"
                                @click="scrollToSection(section.id)"
                                class="block w-full rounded-full px-4 py-2.5 text-left text-sm transition-colors"
                                :class="
                                    activeSection === section.id
                                        ? 'bg-black font-medium text-white dark:bg-white dark:text-black'
                                        : 'text-black/55 hover:bg-black/[0.04] hover:text-black dark:text-white/55 dark:hover:bg-white/[0.06] dark:hover:text-white'
                                "
                            >
                                {{ section.label }}
                            </button>
                        </nav>
                    </div>
                </Transition>
            </div>

            <!-- ============ CONTENT ============ -->
            <section class="relative pb-16 sm:pb-24">
                <div
                    class="mx-auto w-full max-w-6xl px-5 pt-12 sm:px-8 sm:pt-16"
                >
                    <div
                        class="grid gap-12 lg:grid-cols-[230px_minmax(0,1fr)] lg:gap-16"
                    >
                        <!-- Desktop ToC -->
                        <aside class="hidden lg:block">
                            <div class="sticky top-28">
                                <p
                                    class="text-sm font-medium text-black/45 dark:text-white/45"
                                >
                                    On this page
                                </p>
                                <nav
                                    aria-label="Table of contents"
                                    class="mt-4 border-l border-black/10 dark:border-white/10"
                                >
                                    <button
                                        v-for="section in sections"
                                        :key="section.id"
                                        type="button"
                                        @click="scrollToSection(section.id)"
                                        class="-ml-px block w-full border-l-2 py-1.5 pl-4 text-left text-sm leading-snug transition-colors"
                                        :class="
                                            activeSection === section.id
                                                ? 'border-black font-medium text-black dark:border-white dark:text-white'
                                                : 'border-transparent text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white'
                                        "
                                        :aria-current="
                                            activeSection === section.id
                                                ? 'location'
                                                : undefined
                                        "
                                    >
                                        {{ section.label }}
                                    </button>
                                </nav>

                                <div
                                    class="mt-8 rounded-2xl border border-black/10 bg-black/[0.025] p-5 dark:border-white/10 dark:bg-white/[0.04]"
                                >
                                    <p class="text-sm font-medium">
                                        Need the privacy details?
                                    </p>
                                    <Link
                                        :href="privacy()"
                                        class="group mt-2 inline-flex items-center gap-1.5 text-sm text-black/60 transition-colors hover:text-black dark:text-white/60 dark:hover:text-white"
                                    >
                                        Privacy Policy
                                        <ArrowUpRight
                                            class="size-3.5 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                        />
                                    </Link>
                                </div>
                            </div>
                        </aside>

                        <!-- Article -->
                        <div class="max-w-3xl min-w-0">
                            <div class="legal-prose space-y-10 sm:space-y-12">
                                <section
                                    id="acceptance"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 first:border-t-0 first:pt-0 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >01</span
                                    >
                                    <h2>Acceptance of Terms</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            By accessing or using Finance
                                            Tracker ("the Service"), you agree
                                            to be bound by these Terms of
                                            Service. If you are using the
                                            Service on behalf of an
                                            organization, you represent that you
                                            have the authority to bind that
                                            organization.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="description"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >02</span
                                    >
                                    <h2>Description of Service</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            Finance Tracker provides a personal
                                            financial management platform that
                                            allows users to track income,
                                            expenses, budgets, financial goals,
                                            and generate analytics and reports.
                                            The Service is available in three
                                            tiers: Free, Pro, and Enterprise.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="accounts"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >03</span
                                    >
                                    <h2>User Accounts</h2>
                                    <div class="mt-4 space-y-4">
                                        <ul>
                                            <li>
                                                You must create an account to
                                                use the Service.
                                            </li>
                                            <li>
                                                You are responsible for
                                                maintaining the confidentiality
                                                of your login credentials.
                                            </li>
                                            <li>
                                                You must provide accurate and
                                                complete registration
                                                information.
                                            </li>
                                            <li>
                                                You may not share your account
                                                with others or use another
                                                person's account.
                                            </li>
                                            <li>
                                                You must be at least 13 years of
                                                age to use the Service.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="billing"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >04</span
                                    >
                                    <h2>Subscriptions &amp; Billing</h2>
                                    <div class="mt-4 space-y-4">
                                        <ul>
                                            <li>
                                                Free Tier: Available at no cost
                                                with limited features.
                                            </li>
                                            <li>
                                                Pro Tier: $2/month or $10/year.
                                                Includes a 14-day free trial.
                                            </li>
                                            <li>
                                                Enterprise Tier: $5/month or
                                                $20/year. Custom pricing
                                                available for teams.
                                            </li>
                                            <li>
                                                All payments are non-refundable
                                                except as required by applicable
                                                law.
                                            </li>
                                            <li>
                                                We may change pricing with 30
                                                days notice. Continued use after
                                                changes constitutes acceptance.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="acceptable-use"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >05</span
                                    >
                                    <h2>Acceptable Use</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>You agree not to:</p>
                                        <ul>
                                            <li>
                                                Use the Service for any unlawful
                                                purpose or in violation of any
                                                applicable laws.
                                            </li>
                                            <li>
                                                Attempt to gain unauthorized
                                                access to the Service or its
                                                systems.
                                            </li>
                                            <li>
                                                Interfere with or disrupt the
                                                integrity or performance of the
                                                Service.
                                            </li>
                                            <li>
                                                Upload or transmit viruses,
                                                malware, or any malicious code.
                                            </li>
                                            <li>
                                                Use the Service to store or
                                                transmit infringing, obscene, or
                                                otherwise unlawful material.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="data-ownership"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >06</span
                                    >
                                    <h2>Data Ownership</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            You retain full ownership of all
                                            financial data you enter into the
                                            Service. We claim no intellectual
                                            property rights over your data. We
                                            will not use your data for any
                                            purpose other than providing the
                                            Service to you, except as outlined
                                            in our Privacy Policy.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="availability"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >07</span
                                    >
                                    <h2>Service Availability</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We strive for 99.9% uptime but do
                                            not guarantee uninterrupted access.
                                            The Service may be temporarily
                                            unavailable for maintenance,
                                            updates, or due to circumstances
                                            beyond our control. We will make
                                            reasonable efforts to notify you of
                                            scheduled downtime.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="liability"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >08</span
                                    >
                                    <h2>Limitation of Liability</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            Finance Tracker is provided "as is"
                                            without warranties of any kind. We
                                            shall not be liable for any
                                            indirect, incidental, special,
                                            consequential, or punitive damages
                                            arising from your use of the
                                            Service. Our total liability is
                                            limited to the amount you have paid
                                            us in the 12 months preceding the
                                            claim.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="termination"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >09</span
                                    >
                                    <h2>Termination</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            You may terminate your account at
                                            any time from your account settings.
                                            We may suspend or terminate your
                                            account if you violate these terms.
                                            Upon termination, your data will be
                                            permanently deleted within 30 days.
                                            Pro-rated refunds are not provided
                                            for voluntary termination.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="changes"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >10</span
                                    >
                                    <h2>Changes to Terms</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We may modify these terms at any
                                            time. We will notify you of material
                                            changes via email or in-app
                                            notification. Continued use of the
                                            Service after changes takes effect
                                            constitutes your acceptance of the
                                            new terms.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="governing-law"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >11</span
                                    >
                                    <h2>Governing Law</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            These terms are governed by the laws
                                            of the Republic of the Philippines.
                                            Any disputes shall be resolved in
                                            the courts of Manila, Philippines.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="contact"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="block font-editorial text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >12</span
                                    >
                                    <h2>Contact</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            For questions about these terms,
                                            please contact us at
                                            <a
                                                href="mailto:legal@financetracker.app"
                                                >legal@financetracker.app</a
                                            >.
                                        </p>
                                    </div>
                                </section>
                            </div>

                            <!-- Footer links -->
                            <div
                                data-reveal
                                class="mt-14 flex flex-col items-start gap-4 border-t border-black/10 pt-8 sm:flex-row sm:items-center sm:justify-between dark:border-white/10"
                            >
                                <Link
                                    :href="home()"
                                    class="group inline-flex items-center gap-2 text-sm font-medium transition-opacity hover:opacity-70"
                                >
                                    <ArrowLeft
                                        class="size-4 transition-transform group-hover:-translate-x-0.5"
                                    />
                                    Back to home
                                </Link>
                                <Link
                                    :href="privacy()"
                                    class="inline-flex items-center gap-1.5 text-sm font-medium text-black/60 transition-colors hover:text-black dark:text-white/60 dark:hover:text-white"
                                >
                                    <ExternalLink class="size-3.5" />
                                    View Privacy Policy
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- ============ FOOTER ============ -->
        <footer
            data-reveal
            class="border-t border-black/10 dark:border-white/10"
        >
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
                                <Link
                                    :href="home()"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Home</Link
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
                                    :href="privacy()"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Privacy policy</Link
                                >
                            </li>
                            <li>
                                <Link
                                    :href="terms()"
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

        <!-- ============ BACK TO TOP ============ -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-4 scale-95 opacity-0"
            enter-to-class="translate-y-0 scale-100 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 scale-100 opacity-100"
            leave-to-class="translate-y-4 scale-95 opacity-0"
        >
            <button
                v-if="showBackToTop"
                type="button"
                @click="backToTop"
                class="fixed right-5 bottom-6 z-50 flex size-11 items-center justify-center rounded-full bg-black text-white shadow-lg transition-colors hover:bg-black/80 active:scale-95 sm:right-8 sm:bottom-8 dark:bg-white dark:text-black dark:hover:bg-white/85"
                aria-label="Back to top"
            >
                <ArrowUp class="size-4.5" />
            </button>
        </Transition>
    </div>
</template>

<style scoped>
.legal-page {
    --ring: #000000;
}

.dark .legal-page {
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

/* Legal prose */
.legal-prose h2 {
    margin-top: 0.75rem;
    font-size: 1.5rem;
    line-height: 1.2;
    font-weight: 600;
    letter-spacing: -0.03em;
}

.legal-prose p {
    font-size: 0.9375rem;
    line-height: 1.8;
    color: rgb(0 0 0 / 0.62);
}

.legal-prose ul {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding-left: 1.25rem;
    list-style: disc;
    font-size: 0.9375rem;
    line-height: 1.75;
    color: rgb(0 0 0 / 0.62);
}

.legal-prose ul li::marker {
    color: rgb(0 0 0 / 0.3);
}

.legal-prose strong {
    font-weight: 600;
    color: #000;
}

.legal-prose a {
    font-weight: 500;
    color: #000;
    text-decoration: underline;
    text-decoration-color: rgb(0 0 0 / 0.3);
    text-underline-offset: 4px;
    transition: text-decoration-color 150ms ease;
}

.legal-prose a:hover {
    text-decoration-color: #000;
}

.dark .legal-prose h2,
.dark .legal-prose strong,
.dark .legal-prose a {
    color: #fff;
}

.dark .legal-prose p,
.dark .legal-prose ul {
    color: rgb(255 255 255 / 0.62);
}

.dark .legal-prose ul li::marker {
    color: rgb(255 255 255 / 0.3);
}

.dark .legal-prose a {
    text-decoration-color: rgb(255 255 255 / 0.3);
}

.dark .legal-prose a:hover {
    text-decoration-color: #fff;
}

@media (min-width: 640px) {
    .legal-prose h2 {
        font-size: 1.875rem;
    }

    .legal-prose p,
    .legal-prose ul {
        font-size: 1rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .hero-line {
        animation: none !important;
    }
}
</style>
