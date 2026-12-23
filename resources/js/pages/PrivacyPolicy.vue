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
    { id: 'info-collect', label: '1. Info We Collect' },
    { id: 'info-use', label: '2. How We Use Info' },
    { id: 'zero-knowledge', label: '3. Zero-Knowledge' },
    { id: 'data-sharing', label: '4. Data Sharing' },
    { id: 'data-retention', label: '5. Data Retention' },
    { id: 'your-rights', label: '6. Your Rights' },
    { id: 'security', label: '7. Security' },
    { id: 'cookies', label: '8. Cookies' },
    { id: 'changes', label: '9. Changes' },
    { id: 'contact', label: '10. Contact' },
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
    <Head title="Privacy Policy — Finance Tracker">
        <meta
            name="description"
            content="Finance Tracker Privacy Policy. Learn how we collect, use, and protect your personal financial data with our zero-knowledge architecture."
        />
        <link rel="canonical" :href="absoluteUrl('/privacy', appUrl)" />

        <!-- Open Graph -->
        <meta property="og:title" content="Privacy Policy — Finance Tracker" />
        <meta
            property="og:description"
            content="Our commitment to your privacy. Zero-knowledge architecture ensures even we cannot see your financial data."
        />
        <meta property="og:type" content="website" />
        <meta property="og:url" :content="absoluteUrl('/privacy', appUrl)" />
        <meta
            property="og:image"
            :content="absoluteUrl('/apple-touch-icon.png', appUrl)"
        />
        <meta property="og:site_name" content="Finance Tracker" />
        <meta property="og:locale" content="en_US" />

        <!-- Twitter Card -->
        <meta name="twitter:card" content="summary" />
        <meta name="twitter:title" content="Privacy Policy — Finance Tracker" />
        <meta
            name="twitter:description"
            content="Your financial data stays yours. No tracking, no data mining."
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
                        aria-current="page"
                        class="rounded-full bg-black/[0.06] px-4 py-2 text-sm font-medium text-black transition-colors dark:bg-white/[0.1] dark:text-white"
                    >
                        Privacy
                    </Link>
                    <Link
                        :href="terms()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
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
                    class="font-editorial pointer-events-none absolute top-24 right-[-3rem] hidden text-[28rem] leading-[0.65] text-black/[0.035] italic select-none lg:block dark:text-white/[0.05]"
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
                                Privacy first
                            </p>

                            <h1
                                class="mt-6 text-[clamp(2.75rem,6.4vw,5.25rem)] leading-[0.94] font-semibold tracking-[-0.045em]"
                            >
                                <span class="line-mask">
                                    <span class="hero-line">Privacy</span>
                                </span>
                                <span class="line-mask">
                                    <span
                                        class="hero-line"
                                        style="animation-delay: 0.1s"
                                    >
                                        <em
                                            class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em] italic"
                                        >
                                            Policy.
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
                                Your privacy matters to us. This policy explains
                                how Finance Tracker ("we," "our," or "us")
                                collects, uses, and protects your information
                                when you use our service.
                            </p>
                            <ul
                                class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium text-black/55 dark:text-white/55"
                            >
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    Zero-knowledge by design
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    We never sell your data
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <Check class="size-4" :stroke-width="2.5" />
                                    Export anytime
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
                                        Need the legal terms?
                                    </p>
                                    <Link
                                        :href="terms()"
                                        class="group mt-2 inline-flex items-center gap-1.5 text-sm text-black/60 transition-colors hover:text-black dark:text-white/60 dark:hover:text-white"
                                    >
                                        Terms of Service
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
                                    id="info-collect"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 first:border-t-0 first:pt-0 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >01</span
                                    >
                                    <h2>Information We Collect</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We collect only the information
                                            necessary to provide you with our
                                            financial tracking service:
                                        </p>
                                        <ul>
                                            <li>
                                                <strong
                                                    >Account
                                                    Information:</strong
                                                >
                                                Your email address and encrypted
                                                password when you register.
                                            </li>
                                            <li>
                                                <strong>Financial Data:</strong>
                                                Transaction records, account
                                                balances, budgets, and financial
                                                goals you enter into the system.
                                            </li>
                                            <li>
                                                <strong>Usage Data:</strong>
                                                Anonymous analytics about how
                                                you interact with the app (page
                                                views, feature usage) to help us
                                                improve.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="info-use"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >02</span
                                    >
                                    <h2>How We Use Your Information</h2>
                                    <div class="mt-4 space-y-4">
                                        <ul>
                                            <li>
                                                To provide, maintain, and
                                                improve our financial tracking
                                                service.
                                            </li>
                                            <li>
                                                To generate reports, charts, and
                                                insights based on your financial
                                                data.
                                            </li>
                                            <li>
                                                To communicate with you about
                                                service updates, security
                                                alerts, and support requests.
                                            </li>
                                            <li>
                                                To comply with legal obligations
                                                and enforce our Terms of
                                                Service.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="zero-knowledge"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >03</span
                                    >
                                    <h2>Zero-Knowledge Architecture</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            Finance Tracker employs a
                                            zero-knowledge architecture. Your
                                            financial data is encrypted in
                                            transit (TLS 1.3) and at rest
                                            (AES-256). In plain terms:
                                            <strong
                                                >even we cannot see your actual
                                                financial figures.</strong
                                            >
                                            All sensitive computations happen on
                                            your device. Our servers store
                                            encrypted data that only you can
                                            decrypt with your credentials.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="data-sharing"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >04</span
                                    >
                                    <h2>Data Sharing &amp; Third Parties</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We do not sell, trade, or share your
                                            personal financial data with third
                                            parties. We may share anonymized,
                                            aggregated data that cannot identify
                                            you for analytical purposes. We may
                                            disclose information if required by
                                            law or to protect our rights.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="data-retention"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >05</span
                                    >
                                    <h2>Data Retention</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We retain your data for as long as
                                            your account is active. If you
                                            delete your account, your data is
                                            permanently erased from our servers
                                            within 30 days. Backup copies may
                                            persist temporarily but are securely
                                            purged.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="your-rights"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >06</span
                                    >
                                    <h2>Your Rights</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>You have the right to:</p>
                                        <ul>
                                            <li>
                                                Access, update, or delete your
                                                personal data at any time via
                                                your account settings.
                                            </li>
                                            <li>
                                                Export your data in CSV format.
                                            </li>
                                            <li>
                                                Withdraw consent for data
                                                processing (where applicable).
                                            </li>
                                            <li>
                                                Request a copy of the data we
                                                hold about you.
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    id="security"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >07</span
                                    >
                                    <h2>Security</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We implement industry-standard
                                            security measures including
                                            encryption, regular security audits,
                                            and secure data centers. However, no
                                            method of electronic storage is 100%
                                            secure. We strive to protect your
                                            data while you also play a role —
                                            use a strong, unique password and
                                            enable two-factor authentication.
                                        </p>
                                    </div>
                                </section>

                                <section
                                    id="cookies"
                                    data-reveal
                                    class="legal-section scroll-mt-28 border-t border-black/10 pt-10 dark:border-white/10"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >08</span
                                    >
                                    <h2>Cookies</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We use essential cookies for
                                            authentication and session
                                            management. We do not use tracking
                                            cookies or third-party marketing
                                            cookies. You can control cookie
                                            settings through your browser
                                            preferences.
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
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >09</span
                                    >
                                    <h2>Changes to This Policy</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            We may update this policy from time
                                            to time. We will notify you of
                                            material changes via email or
                                            through the app. Continued use of
                                            the service after changes
                                            constitutes acceptance of the
                                            updated policy.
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
                                        class="font-editorial block text-3xl leading-none text-black/25 italic dark:text-white/25"
                                        >10</span
                                    >
                                    <h2>Contact</h2>
                                    <div class="mt-4 space-y-4">
                                        <p>
                                            If you have questions about this
                                            Privacy Policy, please contact us at
                                            <a
                                                href="mailto:privacy@financetracker.app"
                                                >privacy@financetracker.app</a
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
                                    :href="terms()"
                                    class="inline-flex items-center gap-1.5 text-sm font-medium text-black/60 transition-colors hover:text-black dark:text-white/60 dark:hover:text-white"
                                >
                                    <ExternalLink class="size-3.5" />
                                    View Terms of Service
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
