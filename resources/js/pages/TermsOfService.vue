<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import {
    ArrowUpRight,
    Sun,
    Moon,
    FileText,
    ArrowLeft,
    ArrowUp,
    ChevronDown,
    ShieldCheck,
    ExternalLink,
} from 'lucide-vue-next';
import { onMounted, ref, computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useScrollProgress } from '@/composables/useScrollProgress';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { home } from '@/routes';
import { absoluteUrl } from '@/utils/url';

const { resolvedAppearance, updateAppearance } = useAppearance();
useSmoothScroll();
const { scrollProgress, showBackToTop, scrollToTop } = useScrollProgress();

const appUrl = computed(() => (usePage().props.appUrl as string) || '');
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));

const ldWebsite = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'Finance Tracker',
        url: siteUrl.value,
    }),
);

const isAuthenticated = ref(false);
const mobileMenuOpen = ref(false);
const tocOpen = ref(false);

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

function scrollToSection(id: string) {
    tocOpen.value = false;
    const el = document.getElementById(id);
    if (el) {
        const offset = 80;
        const top = el.getBoundingClientRect().top + window.scrollY - offset;
        window.scrollTo({ top, behavior: 'smooth' });
    }
}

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
    const transition = document.startViewTransition(() =>
        updateAppearance(newTheme),
    );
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

const lastUpdated = 'April 15, 2026';

onMounted(() => {
    isAuthenticated.value = !!(window as any).__inertia_page_props?.auth?.user;

    gsap.from('.legal-header', {
        y: -20,
        opacity: 0,
        duration: 0.6,
        ease: 'power3.out',
        clearProps: 'opacity',
    });

    const heroTl = gsap.timeline();
    heroTl
        .from('.legal-badge', {
            y: 16,
            opacity: 0,
            scale: 0.9,
            duration: 0.5,
            ease: 'back.out(1.7)',
        })
        .from(
            '.legal-title',
            { y: 20, opacity: 0, duration: 0.5, ease: 'power3.out' },
            '-=0.2',
        )
        .from(
            '.legal-meta',
            { y: 12, opacity: 0, duration: 0.4, ease: 'power3.out' },
            '-=0.3',
        );

    gsap.from('.legal-section', {
        y: 20,
        opacity: 0,
        duration: 0.5,
        stagger: 0.06,
        ease: 'power3.out',
        clearProps: 'opacity',
    });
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
        <script type="application/ld+json" v-html="ldWebsite"></script>
    </Head>

    <div class="flex min-h-screen flex-col overflow-x-hidden bg-background">
        <!-- ============ READING PROGRESS BAR ============ -->
        <div class="fixed top-0 right-0 left-0 z-[60] h-0.5 bg-border/10">
            <div
                class="h-full bg-primary transition-[width] duration-150 ease-out"
                :style="{ width: scrollProgress + '%' }"
            ></div>
        </div>

        <!-- Background glows -->
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div
                class="absolute -top-[15%] -left-[10%] h-[50%] w-[50%] rounded-full bg-primary/6 blur-[150px]"
            ></div>
            <div
                class="absolute top-[40%] -right-[5%] h-[35%] w-[35%] rounded-full bg-blue-500/5 blur-[130px]"
            ></div>
        </div>

        <!-- ============ HEADER ============ -->
        <header
            class="legal-header fixed top-0.5 right-0 left-0 z-50 border-b border-border/10 bg-background/70 backdrop-blur-xl supports-[backdrop-filter]:bg-background/60"
        >
            <div
                class="mx-auto flex h-14 w-full max-w-7xl items-center justify-between px-3 sm:h-16 sm:px-8"
            >
                <Link
                    :href="home()"
                    class="group flex shrink-0 items-center gap-2"
                >
                    <div
                        class="flex h-7 w-7 items-center justify-center rounded-xl bg-primary shadow-lg shadow-primary/20 transition-shadow group-hover:shadow-primary/30 sm:h-8 sm:w-8"
                    >
                        <ArrowUpRight
                            class="size-3.5 text-primary-foreground sm:size-4"
                        />
                    </div>
                    <span
                        class="font-display hidden text-sm font-black tracking-tight text-foreground sm:inline sm:text-base"
                        >Finance Tracker</span
                    >
                </Link>

                <!-- Desktop nav -->
                <nav class="hidden items-center gap-1.5 md:flex">
                    <Link
                        :href="home()"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-card/50 hover:text-foreground"
                        >Home</Link
                    >
                    <Link
                        :href="'/privacy'"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-card/50 hover:text-foreground"
                        >Privacy</Link
                    >
                    <div class="mx-1.5 h-5 w-px bg-border/40"></div>
                    <template v-if="isAuthenticated">
                        <Link
                            :href="home()"
                            class="rounded-full bg-primary px-4 py-1.5 text-xs font-bold text-primary-foreground transition-all hover:shadow-lg hover:shadow-primary/20 active:scale-[0.98]"
                            >Dashboard</Link
                        >
                    </template>
                    <template v-else>
                        <Link
                            :href="home()"
                            class="px-3 py-1.5 text-xs font-bold text-muted-foreground transition-all hover:text-foreground"
                            >Get Started</Link
                        >
                    </template>
                    <button
                        @click="toggleTheme"
                        class="ml-1 inline-flex min-h-[32px] min-w-[32px] items-center justify-center rounded-full border border-border/30 bg-card/20 p-2 text-xs text-foreground transition-colors hover:bg-card/50 sm:p-1.5"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="h-3.5 w-3.5"
                        />
                        <Moon v-else class="h-3.5 w-3.5" />
                    </button>
                </nav>

                <!-- Mobile header -->
                <div class="flex items-center gap-1.5 md:hidden">
                    <Link
                        :href="home()"
                        class="flex min-h-[36px] items-center px-2 py-2 text-xs font-bold text-muted-foreground transition-all hover:text-foreground"
                        >Home</Link
                    >
                    <button
                        @click="toggleTheme"
                        class="inline-flex min-h-[36px] min-w-[36px] items-center justify-center rounded-full border border-border/30 bg-card/20 p-2 text-xs text-foreground transition-colors hover:bg-card/50"
                        :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="h-4 w-4"
                        />
                        <Moon v-else class="h-4 w-4" />
                    </button>
                    <button
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="inline-flex min-h-[36px] min-w-[36px] items-center justify-center rounded-full border border-border/30 bg-card/20 p-2 text-xs text-foreground transition-colors hover:bg-card/50"
                        aria-label="Toggle menu"
                    >
                        <svg
                            v-if="!mobileMenuOpen"
                            class="h-4 w-4"
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <svg
                            v-else
                            class="h-4 w-4"
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path d="M18 6L6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Mobile menu dropdown -->
            <Transition
                enter-active-class="transition-all duration-300 ease-out"
                enter-from-class="opacity-0 -translate-y-4"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition-all duration-200 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-4"
            >
                <div
                    v-if="mobileMenuOpen"
                    class="border-t border-border/10 bg-background/95 backdrop-blur-xl md:hidden"
                >
                    <div class="space-y-1 px-4 py-3">
                        <Link
                            :href="home()"
                            @click="mobileMenuOpen = false"
                            class="block rounded-xl px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-card/50"
                            >Home</Link
                        >
                        <Link
                            :href="'/privacy'"
                            @click="mobileMenuOpen = false"
                            class="block rounded-xl px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-card/50"
                        >
                            <span class="flex items-center gap-2"
                                ><ShieldCheck class="size-3.5" /> Privacy
                                Policy</span
                            >
                        </Link>
                        <Link
                            :href="home()"
                            @click="mobileMenuOpen = false"
                            class="block w-full rounded-xl bg-primary px-5 py-2.5 text-center text-sm font-bold text-primary-foreground transition-all hover:shadow-lg hover:shadow-primary/20"
                            >Get Started</Link
                        >
                    </div>
                </div>
            </Transition>
        </header>

        <div class="h-14 sm:h-16"></div>

        <!-- ============ HERO ============ -->
        <section class="relative pt-8 pb-5 sm:pt-12 sm:pb-8 md:pt-14">
            <div class="mx-auto w-full max-w-7xl px-4 text-center sm:px-8">
                <div
                    class="legal-badge inline-flex items-center gap-1.5 rounded-full border border-border/30 bg-card/40 px-3 py-1 text-[10px] font-bold tracking-[0.1em] text-muted-foreground uppercase backdrop-blur-md sm:text-[9px]"
                >
                    <FileText class="size-2.5 text-primary" />
                    Terms of Service
                </div>
                <h1
                    class="legal-title font-display mt-4 text-2xl font-black tracking-tight text-foreground sm:mt-5 sm:text-3xl md:text-4xl lg:text-5xl"
                >
                    Terms of <span class="text-primary italic">Service</span>
                </h1>
                <p
                    class="legal-meta mt-2 text-[11px] font-medium text-muted-foreground/60 sm:text-[11px]"
                >
                    Last updated: {{ lastUpdated }}
                </p>
            </div>
        </section>

        <!-- ============ STICKY TABLE OF CONTENTS (mobile) ============ -->
        <div
            class="sticky top-14 z-40 border-b border-border/10 bg-background/80 backdrop-blur-xl sm:top-16 md:hidden"
        >
            <button
                @click="tocOpen = !tocOpen"
                class="flex w-full items-center justify-between px-4 py-2.5 text-[11px] font-bold text-foreground/80"
            >
                <span class="flex items-center gap-2"
                    ><FileText class="size-3.5 text-primary" /> Jump to
                    section</span
                >
                <ChevronDown
                    class="size-3.5 transition-transform duration-200"
                    :class="tocOpen ? 'rotate-180' : ''"
                />
            </button>
            <Transition
                enter-active-class="transition-all duration-200 ease-out"
                enter-from-class="opacity-0 max-h-0"
                enter-to-class="opacity-100 max-h-[320px]"
                leave-active-class="transition-all duration-150 ease-in"
                leave-from-class="opacity-100 max-h-[320px]"
                leave-to-class="opacity-0 max-h-0"
            >
                <div
                    v-if="tocOpen"
                    class="overflow-hidden border-t border-border/10"
                >
                    <div
                        class="max-h-[280px] space-y-0.5 overflow-y-auto px-3 py-2"
                    >
                        <button
                            v-for="s in sections"
                            :key="s.id"
                            @click="scrollToSection(s.id)"
                            class="block w-full rounded-lg px-3 py-2 text-left text-xs text-muted-foreground/80 transition-colors hover:bg-card/50 hover:text-foreground"
                        >
                            {{ s.label }}
                        </button>
                    </div>
                </div>
            </Transition>
        </div>

        <!-- ============ CONTENT ============ -->
        <section class="legal-content relative pb-14 sm:pb-16 md:pb-20">
            <div class="mx-auto w-full max-w-3xl px-4 sm:px-8">
                <div
                    class="legal-section space-y-5 text-xs leading-relaxed text-muted-foreground/80 sm:space-y-8 sm:text-sm"
                >
                    <div
                        class="rounded-2xl border border-border/20 bg-card/20 p-4 backdrop-blur-sm sm:p-6"
                    >
                        <p class="font-medium text-foreground/80">
                            By using Finance Tracker, you agree to these terms.
                            Please read them carefully. If you do not agree,
                            please do not use the service.
                        </p>
                    </div>

                    <div
                        id="acceptance"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            1. Acceptance of Terms
                        </h2>
                        <p>
                            By accessing or using Finance Tracker ("the
                            Service"), you agree to be bound by these Terms of
                            Service. If you are using the Service on behalf of
                            an organization, you represent that you have the
                            authority to bind that organization.
                        </p>
                    </div>

                    <div
                        id="description"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            2. Description of Service
                        </h2>
                        <p>
                            Finance Tracker provides a personal financial
                            management platform that allows users to track
                            income, expenses, budgets, financial goals, and
                            generate analytics and reports. The Service is
                            available in three tiers: Free, Pro, and Enterprise.
                        </p>
                    </div>

                    <div
                        id="accounts"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            3. User Accounts
                        </h2>
                        <ul class="list-disc space-y-1.5 pl-5">
                            <li>
                                You must create an account to use the Service.
                            </li>
                            <li>
                                You are responsible for maintaining the
                                confidentiality of your login credentials.
                            </li>
                            <li>
                                You must provide accurate and complete
                                registration information.
                            </li>
                            <li>
                                You may not share your account with others or
                                use another person's account.
                            </li>
                            <li>
                                You must be at least 13 years of age to use the
                                Service.
                            </li>
                        </ul>
                    </div>

                    <div
                        id="billing"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            4. Subscriptions &amp; Billing
                        </h2>
                        <ul class="list-disc space-y-1.5 pl-5">
                            <li>
                                Free Tier: Available at no cost with limited
                                features.
                            </li>
                            <li>
                                Pro Tier: $2/month or $10/year. Includes a
                                14-day free trial.
                            </li>
                            <li>
                                Enterprise Tier: $5/month or $20/year. Custom
                                pricing available for teams.
                            </li>
                            <li>
                                All payments are non-refundable except as
                                required by applicable law.
                            </li>
                            <li>
                                We may change pricing with 30 days notice.
                                Continued use after changes constitutes
                                acceptance.
                            </li>
                        </ul>
                    </div>

                    <div
                        id="acceptable-use"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            5. Acceptable Use
                        </h2>
                        <p>You agree not to:</p>
                        <ul class="list-disc space-y-1.5 pl-5">
                            <li>
                                Use the Service for any unlawful purpose or in
                                violation of any applicable laws.
                            </li>
                            <li>
                                Attempt to gain unauthorized access to the
                                Service or its systems.
                            </li>
                            <li>
                                Interfere with or disrupt the integrity or
                                performance of the Service.
                            </li>
                            <li>
                                Upload or transmit viruses, malware, or any
                                malicious code.
                            </li>
                            <li>
                                Use the Service to store or transmit infringing,
                                obscene, or otherwise unlawful material.
                            </li>
                        </ul>
                    </div>

                    <div
                        id="data-ownership"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            6. Data Ownership
                        </h2>
                        <p>
                            You retain full ownership of all financial data you
                            enter into the Service. We claim no intellectual
                            property rights over your data. We will not use your
                            data for any purpose other than providing the
                            Service to you, except as outlined in our Privacy
                            Policy.
                        </p>
                    </div>

                    <div
                        id="availability"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            7. Service Availability
                        </h2>
                        <p>
                            We strive for 99.9% uptime but do not guarantee
                            uninterrupted access. The Service may be temporarily
                            unavailable for maintenance, updates, or due to
                            circumstances beyond our control. We will make
                            reasonable efforts to notify you of scheduled
                            downtime.
                        </p>
                    </div>

                    <div
                        id="liability"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            8. Limitation of Liability
                        </h2>
                        <p>
                            Finance Tracker is provided "as is" without
                            warranties of any kind. We shall not be liable for
                            any indirect, incidental, special, consequential, or
                            punitive damages arising from your use of the
                            Service. Our total liability is limited to the
                            amount you have paid us in the 12 months preceding
                            the claim.
                        </p>
                    </div>

                    <div
                        id="termination"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            9. Termination
                        </h2>
                        <p>
                            You may terminate your account at any time from your
                            account settings. We may suspend or terminate your
                            account if you violate these terms. Upon
                            termination, your data will be permanently deleted
                            within 30 days. Pro-rated refunds are not provided
                            for voluntary termination.
                        </p>
                    </div>

                    <div
                        id="changes"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            10. Changes to Terms
                        </h2>
                        <p>
                            We may modify these terms at any time. We will
                            notify you of material changes via email or in-app
                            notification. Continued use of the Service after
                            changes takes effect constitutes your acceptance of
                            the new terms.
                        </p>
                    </div>

                    <div
                        id="governing-law"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            11. Governing Law
                        </h2>
                        <p>
                            These terms are governed by the laws of the Republic
                            of the Philippines. Any disputes shall be resolved
                            in the courts of Manila, Philippines.
                        </p>
                    </div>

                    <div
                        id="contact"
                        class="legal-section space-y-3 sm:space-y-4"
                    >
                        <h2
                            class="font-display text-sm font-bold text-foreground sm:text-base"
                        >
                            12. Contact
                        </h2>
                        <p>
                            For questions about these terms, please contact us
                            at
                            <a
                                href="mailto:legal@financetracker.app"
                                class="font-medium text-primary transition-colors hover:text-primary/80"
                                >legal@financetracker.app</a
                            >.
                        </p>
                    </div>

                    <!-- Footer links -->
                    <div
                        class="legal-section flex flex-col items-start gap-3 pt-4 sm:flex-row sm:items-center sm:gap-4"
                    >
                        <Link
                            :href="home()"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-primary transition-colors hover:text-primary/80"
                        >
                            <ArrowLeft class="size-3.5" />
                            Back to Home
                        </Link>
                        <Link
                            :href="'/privacy'"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-muted-foreground transition-colors hover:text-foreground"
                        >
                            <ExternalLink class="size-3.5" />
                            View Privacy Policy
                        </Link>
                    </div>
                </div>

                <!-- Footer note -->
                <div
                    class="legal-section mt-6 border-t border-border/20 pt-4 sm:mt-10 sm:pt-6"
                >
                    <p
                        class="text-center text-[10px] text-muted-foreground/50 sm:text-[10px]"
                    >
                        &copy; {{ new Date().getFullYear() }} Finance Tracker.
                        All rights reserved.
                    </p>
                </div>
            </div>
        </section>

        <!-- ============ BACK TO TOP ============ -->
        <Transition
            enter-active-class="transition-all duration-300 ease-out"
            enter-from-class="opacity-0 translate-y-4 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition-all duration-200 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-4 scale-95"
        >
            <button
                v-if="showBackToTop"
                @click="scrollToTop"
                class="fixed right-4 bottom-6 z-50 flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-lg shadow-primary/25 transition-all hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/30 active:scale-95 sm:right-8 sm:bottom-8 sm:h-11 sm:w-11"
                aria-label="Back to top"
            >
                <ArrowUp class="size-4 sm:size-4.5" />
            </button>
        </Transition>
    </div>
</template>

<style scoped>
html {
    scroll-behavior: smooth;
}
</style>
