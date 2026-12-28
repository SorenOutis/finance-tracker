<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    Clock,
    Lock,
    Menu,
    Moon,
    Plus,
    ShieldCheck,
    Smartphone,
    Star,
    Sun,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Component } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, home, login, pricing, privacy, terms } from '@/routes';
import { absoluteUrl } from '@/utils/url';

const { resolvedAppearance, updateAppearance } = useAppearance();
const { lenis } = useSmoothScroll();
const page = usePage();

type TierContent = {
    name: string;
    description: string;
    features: string[];
    trialText: string;
    trialDays: number;
};

const props = defineProps<{
    currency?: { code: string; symbol: string };
    prices?: {
        pro?: { monthly: number | null; yearly: number | null };
        enterprise?: { monthly: number | null; yearly: number | null };
    };
    tiers?: {
        pro?: Partial<TierContent>;
        enterprise?: Partial<TierContent>;
    };
}>();

const currencySymbol = computed(() => props.currency?.symbol ?? '$');
const proMonthlyPrice = computed(() => props.prices?.pro?.monthly ?? 2);
const proYearlyPrice = computed(() => props.prices?.pro?.yearly ?? 10);
const enterpriseMonthlyPrice = computed(
    () => props.prices?.enterprise?.monthly ?? 5,
);
const enterpriseYearlyPrice = computed(
    () => props.prices?.enterprise?.yearly ?? 20,
);

const proTier = computed<TierContent>(() => ({
    name: props.tiers?.pro?.name || 'Pro',
    description:
        props.tiers?.pro?.description ?? 'Full control over your finances.',
    features: props.tiers?.pro?.features ?? [
        'Everything in Free',
        'Priority email support',
    ],
    trialText: props.tiers?.pro?.trialText ?? '14-day free trial',
    trialDays: props.tiers?.pro?.trialDays ?? 14,
}));

const enterpriseTier = computed<TierContent>(() => ({
    name: props.tiers?.enterprise?.name || 'Enterprise',
    description:
        props.tiers?.enterprise?.description ?? 'For teams & businesses.',
    features: props.tiers?.enterprise?.features ?? [
        'Everything in Pro',
        'Unlimited team members',
        'Custom integrations',
        'Dedicated account manager',
        'SLA guarantee (99.9% uptime)',
        'On-premise deployment',
        'Custom reporting',
        'API access & webhooks',
    ],
    trialText: props.tiers?.enterprise?.trialText ?? '',
    trialDays: props.tiers?.enterprise?.trialDays ?? 0,
}));

const proTrialText = computed(() => proTier.value.trialText.trim());

const formatPrice = (price: number): string =>
    Number.isInteger(price) ? String(price) : price.toFixed(2);

const metaDescription = computed(() => {
    const base = `Choose the perfect plan for your financial journey. Free, ${proTier.value.name} (${currencySymbol.value}${formatPrice(proMonthlyPrice.value)}/mo), and ${enterpriseTier.value.name} (${currencySymbol.value}${formatPrice(enterpriseMonthlyPrice.value)}/mo) tiers with transparent pricing, no hidden fees`;

    return proTrialText.value
        ? `${base}, and a ${proTrialText.value}.`
        : `${base}.`;
});

const ogDescription = computed(
    () =>
        `Choose the perfect plan for your financial journey. Start free with the basics, go ${proTier.value.name} for ${currencySymbol.value}${formatPrice(proMonthlyPrice.value)}/mo, or scale with ${enterpriseTier.value.name} at ${currencySymbol.value}${formatPrice(enterpriseMonthlyPrice.value)}/mo. No hidden fees.`,
);

const twitterDescription = computed(
    () =>
        `Start free, upgrade when you need more. ${proTier.value.name} from ${currencySymbol.value}${formatPrice(proMonthlyPrice.value)}/mo, ${enterpriseTier.value.name} from ${currencySymbol.value}${formatPrice(enterpriseMonthlyPrice.value)}/mo. Transparent pricing, no surprises.`,
);

const appUrl = computed(() => (page.props.appUrl as string) || '');
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));
const pricingUrl = computed(() => absoluteUrl('/pricing', appUrl.value));
const isAuthenticated = computed(() => !!(page.props.auth as any)?.user);
const currentYear = new Date().getFullYear();

// JSON-LD structured data
const ldWebsite = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'FINORA',
        url: siteUrl.value,
        description: `Choose the perfect plan for your financial journey. Free, ${proTier.value.name} (${currencySymbol.value}${formatPrice(proMonthlyPrice.value)}/mo), and ${enterpriseTier.value.name} (${currencySymbol.value}${formatPrice(enterpriseMonthlyPrice.value)}/mo) tiers with transparent pricing.`,
    }),
);

const ldOrganization = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Organization',
        name: 'FINORA',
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
            {
                '@type': 'ListItem',
                position: 2,
                name: 'Pricing',
                item: pricingUrl.value,
            },
        ],
    }),
);

type Tier = {
    name: string;
    description: string;
    monthlyPrice: number;
    annualPrice: number;
    currency: string;
    popular: boolean;
    cta: string;
    trialText: string;
    trialDays: number;
    features: { text: string; included: boolean }[];
};

type ComparisonValue = string | boolean;
type ComparisonRow = {
    feature: string;
    free: ComparisonValue;
    pro: ComparisonValue;
    enterprise: ComparisonValue;
};
type ComparisonCategory = {
    category: string;
    rows: ComparisonRow[];
};

const mobileMenuOpen = ref(false);
const scrolled = ref(false);
const isAnnual = ref(false);
const rootRef = ref<HTMLElement | null>(null);

const pricingTiers = computed<Tier[]>(() => [
    {
        name: 'Free',
        description: 'Get started with the basics.',
        monthlyPrice: 0,
        annualPrice: 0,
        currency: currencySymbol.value,
        popular: false,
        cta: 'Get started',
        trialText: '',
        trialDays: 0,
        features: [
            { text: 'Unlimited transactions', included: true },
            { text: 'Full dashboard & analytics', included: true },
            { text: 'Unlimited financial goals', included: true },
            { text: 'Budgets & recurring automation', included: true },
            { text: 'Custom categories & envelopes', included: true },
            { text: 'CSV import & export', included: true },
            { text: 'AI Copilot & what-if simulator', included: true },
            { text: 'Community support', included: true },
        ],
    },
    {
        name: proTier.value.name,
        description: proTier.value.description,
        monthlyPrice: proMonthlyPrice.value,
        annualPrice: proYearlyPrice.value,
        currency: currencySymbol.value,
        popular: true,
        cta: proTrialText.value
            ? 'Start free trial'
            : `Get ${proTier.value.name}`,
        trialText: proTrialText.value,
        trialDays: proTier.value.trialDays,
        features: proTier.value.features.map((feature) => ({
            text: feature,
            included: true,
        })),
    },
    {
        name: enterpriseTier.value.name,
        description: enterpriseTier.value.description,
        monthlyPrice: enterpriseMonthlyPrice.value,
        annualPrice: enterpriseYearlyPrice.value,
        currency: currencySymbol.value,
        popular: false,
        cta: `Get ${enterpriseTier.value.name}`,
        trialText: enterpriseTier.value.trialText.trim(),
        trialDays: enterpriseTier.value.trialDays,
        features: enterpriseTier.value.features.map((feature) => ({
            text: feature,
            included: true,
        })),
    },
]);

const faqs = computed(() => [
    {
        q: 'Can I switch plans at any time?',
        a: 'Yes! Upgrade or downgrade anytime. Upgrades are prorated, downgrades apply at your next billing cycle.',
    },
    {
        q: `Is there a free trial for ${proTier.value.name}?`,
        a: proTrialText.value
            ? `Absolutely! ${proTrialText.value} with full access. No credit card required — cancel anytime.`
            : 'There is no free trial right now. You can cancel anytime.',
    },
    {
        q: 'What payment methods do you accept?',
        a: `All major credit cards (Visa, Mastercard, AmEx), PayPal, and GCash. ${enterpriseTier.value.name} plans also support bank transfers.`,
    },
    {
        q: 'Is my financial data secure?',
        a: 'AES-256 encryption at rest, TLS 1.3 in transit. Zero-knowledge architecture means even we cannot see your numbers.',
    },
]);

const highlights = computed<{ icon: Component; title: string; desc: string }[]>(
    () => {
        const items: { icon: Component; title: string; desc: string }[] = [
            {
                icon: ShieldCheck,
                title: 'Bank-grade security',
                desc: 'AES-256 encryption, zero-knowledge architecture, SOC 2 compliance.',
            },
        ];

        if (proTrialText.value) {
            items.push({
                icon: Clock,
                title: proTrialText.value,
                desc: `Try ${proTier.value.name} free. No credit card required, cancel anytime.`,
            });
        }

        items.push({
            icon: Users,
            title: 'Team collaboration',
            desc: 'Shared budgets, goals, and real-time sync across all your devices.',
        });

        return items;
    },
);

const comparisonCategories: ComparisonCategory[] = [
    {
        category: 'Transactions',
        rows: [
            {
                feature: 'Monthly transactions',
                free: 'Unlimited',
                pro: 'Unlimited',
                enterprise: 'Unlimited',
            },
            {
                feature: 'Recurring automation',
                free: true,
                pro: true,
                enterprise: true,
            },
            { feature: 'CSV import', free: true, pro: true, enterprise: true },
            { feature: 'CSV export', free: true, pro: true, enterprise: true },
        ],
    },
    {
        category: 'Dashboard & Analytics',
        rows: [
            {
                feature: 'Dashboard',
                free: 'Full',
                pro: 'Full',
                enterprise: 'Full + Custom',
            },
            {
                feature: 'Advanced analytics',
                free: true,
                pro: true,
                enterprise: true,
            },
            {
                feature: 'Custom reporting',
                free: false,
                pro: false,
                enterprise: true,
            },
            {
                feature: 'Financial goals',
                free: 'Unlimited',
                pro: 'Unlimited',
                enterprise: 'Unlimited',
            },
        ],
    },
    {
        category: 'Management',
        rows: [
            { feature: 'Budgets', free: true, pro: true, enterprise: true },
            {
                feature: 'Custom categories',
                free: true,
                pro: true,
                enterprise: true,
            },
            { feature: 'Envelopes', free: true, pro: true, enterprise: true },
            {
                feature: 'Multi-account sync',
                free: true,
                pro: true,
                enterprise: true,
            },
        ],
    },
    {
        category: 'Team & Support',
        rows: [
            {
                feature: 'Team members',
                free: '1',
                pro: '1',
                enterprise: 'Unlimited',
            },
            {
                feature: 'Support',
                free: 'Community',
                pro: 'Priority Email',
                enterprise: 'Dedicated Manager',
            },
            {
                feature: 'Custom integrations',
                free: false,
                pro: false,
                enterprise: true,
            },
            {
                feature: 'API access & webhooks',
                free: false,
                pro: false,
                enterprise: true,
            },
        ],
    },
];

const displayPrice = (tier: Tier): number =>
    tier.annualPrice === 0
        ? 0
        : isAnnual.value
          ? tier.annualPrice
          : tier.monthlyPrice;

const priceSuffix = (tier: Tier): string => {
    if (tier.annualPrice === 0) {
        return '/forever';
    }

    return isAnnual.value ? '/yr' : '/mo';
};

const annualSavings = (tier: Tier): number =>
    tier.monthlyPrice * 12 - tier.annualPrice;

const pricingFootnote = computed(() =>
    ['No hidden fees', 'Cancel anytime', proTrialText.value]
        .filter(Boolean)
        .join(' · '),
);

const tierHref = (tier: Tier) => {
    if (tier.name === 'Free') {
        return isAuthenticated.value ? dashboard() : login();
    }

    return isAuthenticated.value ? '/settings/billing' : login();
};

let animationContext: gsap.Context | null = null;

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
    }, rootRef);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleResize);
    animationContext?.revert();
    document.body.style.overflow = '';
});
</script>

<template>
    <Head title="Pricing">
        <meta name="description" :content="metaDescription" />
        <meta
            name="keywords"
            content="finance tracker pricing, budgeting app plans, personal finance subscription, free finance app, pro finance plan"
        />
        <link rel="canonical" :href="absoluteUrl('/pricing', appUrl)" />

        <!-- Open Graph -->
        <meta property="og:title" content="Pricing — FINORA" />
        <meta property="og:description" :content="ogDescription" />
        <meta property="og:type" content="website" />
        <meta property="og:url" :content="absoluteUrl('/pricing', appUrl)" />
        <meta
            property="og:image"
            :content="absoluteUrl('/apple-touch-icon.png', appUrl)"
        />
        <meta property="og:image:width" content="166" />
        <meta property="og:image:height" content="166" />
        <meta property="og:image:alt" content="FINORA Logo" />
        <meta property="og:site_name" content="FINORA" />
        <meta property="og:locale" content="en_US" />

        <!-- Twitter Card -->
        <meta name="twitter:card" content="summary" />
        <meta name="twitter:title" content="Pricing — FINORA" />
        <meta name="twitter:description" :content="twitterDescription" />
        <meta
            name="twitter:image"
            :content="absoluteUrl('/apple-touch-icon.png', appUrl)"
        />

        <!-- JSON-LD Structured Data -->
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
        class="pricing-page min-h-screen overflow-x-hidden bg-white text-black selection:bg-black selection:text-white dark:bg-black dark:text-white dark:selection:bg-white dark:selection:text-black"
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
                    aria-label="FINORA home"
                >
                    <span
                        class="flex size-9 items-center justify-center rounded-[11px] bg-white p-1.5 ring-1 ring-black/10 transition-transform duration-300 group-hover:rotate-6 dark:ring-white/15"
                    >
                        <AppLogoIcon class="size-full" />
                    </span>
                    <span class="text-[15px] font-semibold tracking-[-0.02em]">
                        FINORA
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
                    <a
                        href="#pricing"
                        @click.prevent="goTo('#pricing')"
                        aria-current="page"
                        class="rounded-full bg-black/[0.06] px-4 py-2 text-sm font-medium text-black transition-colors dark:bg-white/[0.1] dark:text-white"
                    >
                        Pricing
                    </a>
                    <a
                        href="#compare"
                        @click.prevent="goTo('#compare')"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        Compare
                    </a>
                    <a
                        href="#faq"
                        @click.prevent="goTo('#faq')"
                        class="rounded-full px-4 py-2 text-sm font-medium text-black/60 transition-colors hover:bg-black/[0.05] hover:text-black dark:text-white/60 dark:hover:bg-white/[0.08] dark:hover:text-white"
                    >
                        FAQ
                    </a>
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
                            <a
                                href="#pricing"
                                @click.prevent="goTo('#pricing')"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Pricing
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </a>
                            <a
                                href="#compare"
                                @click.prevent="goTo('#compare')"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                Compare
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </a>
                            <a
                                href="#faq"
                                @click.prevent="goTo('#faq')"
                                class="flex items-center justify-between py-5 text-3xl font-semibold tracking-[-0.03em]"
                            >
                                FAQ
                                <ArrowUpRight
                                    class="size-6 text-black/35 dark:text-white/35"
                                />
                            </a>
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
                class="relative overflow-hidden pt-28 pb-14 sm:pt-36 sm:pb-16 lg:pt-40 lg:pb-20"
            >
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute top-24 right-[-3rem] hidden font-editorial text-[28rem] leading-[0.65] text-black/[0.035] italic select-none lg:block dark:text-white/[0.05]"
                >
                    $
                </span>

                <div
                    class="relative z-10 mx-auto w-full max-w-5xl px-5 text-center sm:px-8"
                >
                    <p
                        class="animate-fade-up flex items-center justify-center gap-3 text-sm font-medium text-black/55 dark:text-white/55"
                    >
                        <span
                            class="h-px w-8 bg-black/30 dark:bg-white/30"
                        ></span>
                        Simple, transparent pricing
                        <span
                            class="h-px w-8 bg-black/30 dark:bg-white/30"
                        ></span>
                    </p>

                    <h1
                        class="mt-6 text-[clamp(2.75rem,6.4vw,5.25rem)] leading-[0.94] font-semibold tracking-[-0.045em]"
                    >
                        <span class="line-mask">
                            <span class="hero-line">Choose the plan</span>
                        </span>
                        <span class="line-mask">
                            <span
                                class="hero-line"
                                style="animation-delay: 0.08s"
                            >
                                that fits
                            </span>
                        </span>
                        <span class="line-mask">
                            <span
                                class="hero-line"
                                style="animation-delay: 0.16s"
                            >
                                <em
                                    class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em] italic"
                                >
                                    your life.
                                </em>
                            </span>
                        </span>
                    </h1>

                    <p
                        class="animate-fade-up stagger-2 mx-auto mt-7 max-w-md text-base leading-relaxed text-black/60 sm:text-lg dark:text-white/60"
                    >
                        No hidden fees. No surprises. Start free, upgrade when
                        you need more.
                    </p>

                    <!-- Billing toggle -->
                    <div
                        class="animate-fade-up stagger-3 mt-9 flex flex-wrap items-center justify-center gap-x-4 gap-y-3"
                    >
                        <div
                            class="inline-flex items-center gap-3 rounded-full border border-black/10 bg-black/[0.025] p-1.5 pl-4 dark:border-white/10 dark:bg-white/[0.04]"
                        >
                            <button
                                type="button"
                                @click="isAnnual = false"
                                :aria-pressed="!isAnnual"
                                class="text-sm font-medium transition-colors"
                                :class="
                                    !isAnnual
                                        ? 'text-black dark:text-white'
                                        : 'text-black/40 hover:text-black/70 dark:text-white/40 dark:hover:text-white/70'
                                "
                            >
                                Monthly
                            </button>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="isAnnual"
                                aria-label="Toggle annual billing"
                                @click="isAnnual = !isAnnual"
                                class="relative inline-flex h-7 w-12 items-center rounded-full border transition-colors duration-300 focus-visible:ring-2 focus-visible:ring-black/40 focus-visible:outline-none dark:focus-visible:ring-white/40"
                                :class="
                                    isAnnual
                                        ? 'border-black bg-black dark:border-white dark:bg-white'
                                        : 'border-black/15 bg-white dark:border-white/20 dark:bg-black'
                                "
                            >
                                <span
                                    class="pointer-events-none inline-block size-5 rounded-full shadow-sm transition-transform duration-300"
                                    :class="
                                        isAnnual
                                            ? 'translate-x-[1.6rem] bg-white dark:bg-black'
                                            : 'translate-x-0.5 bg-black/70 dark:bg-white/70'
                                    "
                                ></span>
                            </button>
                            <button
                                type="button"
                                @click="isAnnual = true"
                                :aria-pressed="isAnnual"
                                class="text-sm font-medium transition-colors"
                                :class="
                                    isAnnual
                                        ? 'text-black dark:text-white'
                                        : 'text-black/40 hover:text-black/70 dark:text-white/40 dark:hover:text-white/70'
                                "
                            >
                                Annual
                            </button>
                            <span
                                class="mr-1 inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-medium transition-colors"
                                :class="
                                    isAnnual
                                        ? 'bg-black text-white dark:bg-white dark:text-black'
                                        : 'bg-black/[0.06] text-black/60 dark:bg-white/10 dark:text-white/60'
                                "
                            >
                                Save up to 67%
                            </span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ PRICING CARDS ============ -->
            <section id="pricing" class="scroll-mt-20 pb-20 sm:pb-28">
                <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <div
                        class="mx-auto grid max-w-5xl gap-4 md:grid-cols-3 lg:gap-5"
                    >
                        <article
                            v-for="(tier, index) in pricingTiers"
                            :key="tier.name"
                            data-reveal
                            :data-reveal-delay="index * 0.08"
                            class="relative flex h-full flex-col rounded-[1.75rem] border p-6 sm:p-8"
                            :class="
                                tier.popular
                                    ? 'border-black bg-black text-white shadow-[0_30px_60px_-30px_rgba(0,0,0,0.5)] dark:border-white dark:bg-white dark:text-black dark:shadow-[0_30px_60px_-30px_rgba(255,255,255,0.18)]'
                                    : 'border-black/10 bg-black/[0.025] transition-colors hover:border-black/25 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25'
                            "
                        >
                            <!-- Card header -->
                            <div class="flex items-center justify-between">
                                <h3
                                    class="text-xl font-semibold tracking-[-0.025em]"
                                >
                                    {{ tier.name }}
                                </h3>
                                <span
                                    v-if="tier.popular"
                                    class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-[11px] font-medium text-black dark:bg-black dark:text-white"
                                >
                                    <Star class="size-3 fill-current" />
                                    Most popular
                                </span>
                                <span
                                    v-else
                                    aria-hidden="true"
                                    class="font-editorial text-2xl leading-none italic opacity-35"
                                >
                                    0{{ index + 1 }}
                                </span>
                            </div>
                            <p
                                class="mt-2 text-sm leading-relaxed"
                                :class="
                                    tier.popular
                                        ? 'text-white/60 dark:text-black/60'
                                        : 'text-black/55 dark:text-white/55'
                                "
                            >
                                {{ tier.description }}
                            </p>

                            <!-- Price -->
                            <div class="mt-8 min-h-[5.25rem]">
                                <div class="flex items-end gap-1">
                                    <span
                                        class="text-[2.75rem] leading-none font-semibold tracking-[-0.04em] tabular-nums"
                                    >
                                        {{ tier.currency
                                        }}{{ formatPrice(displayPrice(tier)) }}
                                    </span>
                                    <span
                                        class="mb-1.5 text-sm font-medium"
                                        :class="
                                            tier.popular
                                                ? 'text-white/60 dark:text-black/60'
                                                : 'text-black/55 dark:text-white/55'
                                        "
                                    >
                                        {{ priceSuffix(tier) }}
                                    </span>
                                </div>
                                <p
                                    v-if="isAnnual && tier.annualPrice > 0"
                                    class="mt-3 text-xs font-medium"
                                    :class="
                                        tier.popular
                                            ? 'text-white/75 dark:text-black/75'
                                            : 'text-black/55 dark:text-white/55'
                                    "
                                >
                                    {{ currencySymbol
                                    }}{{ formatPrice(tier.annualPrice) }}/yr —
                                    save {{ currencySymbol
                                    }}{{ formatPrice(annualSavings(tier)) }}/yr
                                </p>
                                <p
                                    v-else-if="tier.annualPrice === 0"
                                    class="mt-3 text-xs font-medium"
                                    :class="
                                        tier.popular
                                            ? 'text-white/75 dark:text-black/75'
                                            : 'text-black/55 dark:text-white/55'
                                    "
                                >
                                    Free forever. No card required.
                                </p>
                            </div>

                            <p
                                v-if="tier.trialText"
                                class="text-xs font-semibold"
                                :class="
                                    tier.popular
                                        ? 'text-white/75 dark:text-black/75'
                                        : 'text-primary'
                                "
                            >
                                {{ tier.trialText }}
                            </p>

                            <!-- CTA -->
                            <Link
                                :href="tierHref(tier)"
                                class="group inline-flex h-11 w-full items-center justify-center gap-1.5 rounded-full text-sm font-medium transition-all active:scale-[0.98]"
                                :class="
                                    tier.popular
                                        ? 'bg-white text-black hover:bg-white/85 dark:bg-black dark:text-white dark:hover:bg-black/85'
                                        : 'border border-black/15 hover:border-black/40 hover:bg-black/[0.03] dark:border-white/20 dark:hover:border-white/45 dark:hover:bg-white/[0.05]'
                                "
                            >
                                {{ tier.cta }}
                                <ArrowRight
                                    class="size-4 transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>

                            <!-- Features -->
                            <div
                                v-if="tier.features.length"
                                class="mt-8 border-t pt-6"
                                :class="
                                    tier.popular
                                        ? 'border-white/15 dark:border-black/15'
                                        : 'border-black/10 dark:border-white/10'
                                "
                            >
                                <p
                                    class="text-xs font-medium"
                                    :class="
                                        tier.popular
                                            ? 'text-white/50 dark:text-black/50'
                                            : 'text-black/50 dark:text-white/50'
                                    "
                                >
                                    What's included
                                </p>
                                <ul class="mt-4 space-y-3">
                                    <li
                                        v-for="feature in tier.features"
                                        :key="feature.text"
                                        class="flex items-start gap-2.5"
                                    >
                                        <Check
                                            v-if="feature.included"
                                            class="mt-0.5 size-4 shrink-0"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else
                                            class="mt-0.5 size-4 shrink-0 opacity-35"
                                        />
                                        <span
                                            class="text-sm leading-relaxed"
                                            :class="
                                                feature.included
                                                    ? 'opacity-85'
                                                    : 'line-through opacity-40'
                                            "
                                        >
                                            {{ feature.text }}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </article>
                    </div>

                    <p
                        data-reveal
                        class="mt-8 text-center text-sm font-medium text-black/50 dark:text-white/50"
                    >
                        {{ pricingFootnote }}
                    </p>
                </div>
            </section>

            <!-- ============ FEATURE COMPARISON TABLE ============ -->
            <section
                id="compare"
                class="scroll-mt-20 border-t border-black/10 py-20 sm:py-28 dark:border-white/10"
            >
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
                                Compare plans
                            </p>
                            <h2
                                class="mt-5 max-w-2xl text-[clamp(2.25rem,4.5vw,3.75rem)] leading-[1.02] font-semibold tracking-[-0.04em]"
                            >
                                Everything you get,
                                <br />
                                <em
                                    class="font-editorial text-[1.06em] leading-[0.9] font-normal tracking-[-0.01em]"
                                    >side by side.</em
                                >
                            </h2>
                        </div>
                        <p
                            class="max-w-sm text-base leading-relaxed text-black/55 md:justify-self-end dark:text-white/55"
                        >
                            A clear look at what's included in every plan, from
                            everyday tracking to teams.
                        </p>
                    </div>

                    <!-- Desktop comparison table -->
                    <div
                        data-reveal
                        class="mt-12 hidden overflow-hidden rounded-[1.75rem] border border-black/10 bg-black/[0.015] md:block dark:border-white/10 dark:bg-white/[0.025]"
                    >
                        <table
                            class="w-full table-fixed border-collapse text-left"
                        >
                            <caption class="sr-only">
                                Plan feature comparison
                            </caption>
                            <colgroup>
                                <col class="w-[40%]" />
                                <col class="w-[20%]" />
                                <col class="w-[20%]" />
                                <col class="w-[20%]" />
                            </colgroup>
                            <thead>
                                <tr
                                    class="border-b border-black/10 dark:border-white/10"
                                >
                                    <th
                                        scope="col"
                                        class="px-6 py-5 text-sm font-medium text-black/45 dark:text-white/45"
                                    >
                                        Feature
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-5 text-center text-sm font-semibold"
                                    >
                                        Free
                                    </th>
                                    <th
                                        scope="col"
                                        class="bg-black/[0.03] px-4 py-5 text-center dark:bg-white/[0.05]"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full bg-black px-3 py-1 text-xs font-medium text-white dark:bg-white dark:text-black"
                                        >
                                            <Star class="size-3 fill-current" />
                                            {{ proTier.name }}
                                        </span>
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-5 text-center text-sm font-semibold"
                                    >
                                        {{ enterpriseTier.name }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                v-for="cat in comparisonCategories"
                                :key="cat.category"
                            >
                                <tr
                                    class="border-t border-black/10 bg-black/[0.025] dark:border-white/10 dark:bg-white/[0.04]"
                                >
                                    <th
                                        colspan="4"
                                        scope="colgroup"
                                        class="px-6 py-3 text-left"
                                    >
                                        <span
                                            class="font-editorial text-xl font-normal text-black/60 italic dark:text-white/60"
                                        >
                                            {{ cat.category }}
                                        </span>
                                    </th>
                                </tr>
                                <tr
                                    v-for="row in cat.rows"
                                    :key="row.feature"
                                    class="comparison-row border-t border-black/5 dark:border-white/5"
                                >
                                    <th
                                        scope="row"
                                        class="px-6 py-4 text-sm font-medium text-black/80 dark:text-white/80"
                                    >
                                        {{ row.feature }}
                                    </th>
                                    <td class="px-4 py-4 text-center">
                                        <Check
                                            v-if="row.free === true"
                                            class="mx-auto size-4"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.free === false"
                                            class="mx-auto size-4 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-sm text-black/60 dark:text-white/60"
                                            >{{ row.free }}</span
                                        >
                                    </td>
                                    <td
                                        class="bg-black/[0.03] px-4 py-4 text-center dark:bg-white/[0.05]"
                                    >
                                        <Check
                                            v-if="row.pro === true"
                                            class="mx-auto size-4"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.pro === false"
                                            class="mx-auto size-4 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-sm text-black/60 dark:text-white/60"
                                            >{{ row.pro }}</span
                                        >
                                    </td>
                                    <td class="px-4 py-4 text-center">
                                        <Check
                                            v-if="row.enterprise === true"
                                            class="mx-auto size-4"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.enterprise === false"
                                            class="mx-auto size-4 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-sm text-black/60 dark:text-white/60"
                                            >{{ row.enterprise }}</span
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile comparison cards -->
                    <div class="mt-10 space-y-4 md:hidden">
                        <div
                            v-for="(cat, ci) in comparisonCategories"
                            :key="cat.category"
                            data-reveal
                            :data-reveal-delay="ci * 0.05"
                            class="overflow-hidden rounded-[1.5rem] border border-black/10 bg-black/[0.015] dark:border-white/10 dark:bg-white/[0.025]"
                        >
                            <p
                                class="border-b border-black/10 px-5 py-3 font-editorial text-xl text-black/60 italic dark:border-white/10 dark:text-white/60"
                            >
                                {{ cat.category }}
                            </p>
                            <div
                                v-for="row in cat.rows"
                                :key="row.feature"
                                class="flex items-center justify-between gap-3 border-b border-black/5 px-5 py-3 last:border-b-0 dark:border-white/5"
                            >
                                <span
                                    class="min-w-0 flex-1 text-sm font-medium text-black/80 dark:text-white/80"
                                >
                                    {{ row.feature }}
                                </span>
                                <div class="flex shrink-0 items-center gap-1">
                                    <!-- Free -->
                                    <div
                                        class="flex w-11 flex-col items-center gap-1"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-black/40 dark:text-white/40"
                                            >Free</span
                                        >
                                        <Check
                                            v-if="row.free === true"
                                            class="size-3.5"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.free === false"
                                            class="size-3.5 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-center text-[11px] leading-tight text-black/60 dark:text-white/60"
                                            >{{ row.free }}</span
                                        >
                                    </div>
                                    <!-- Pro -->
                                    <div
                                        class="flex w-11 flex-col items-center gap-1 rounded-xl bg-black/[0.04] py-1.5 dark:bg-white/[0.06]"
                                    >
                                        <span
                                            class="max-w-full truncate text-[10px] font-semibold text-black dark:text-white"
                                            >{{ proTier.name }}</span
                                        >
                                        <Check
                                            v-if="row.pro === true"
                                            class="size-3.5"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.pro === false"
                                            class="size-3.5 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-center text-[11px] leading-tight text-black/60 dark:text-white/60"
                                            >{{ row.pro }}</span
                                        >
                                    </div>
                                    <!-- Enterprise -->
                                    <div
                                        class="flex w-11 flex-col items-center gap-1"
                                    >
                                        <span
                                            class="max-w-full truncate text-[10px] font-medium text-black/40 dark:text-white/40"
                                            >{{ enterpriseTier.name }}</span
                                        >
                                        <Check
                                            v-if="row.enterprise === true"
                                            class="size-3.5"
                                            :stroke-width="2.5"
                                        />
                                        <X
                                            v-else-if="row.enterprise === false"
                                            class="size-3.5 text-black/25 dark:text-white/25"
                                        />
                                        <span
                                            v-else
                                            class="text-center text-[11px] leading-tight text-black/60 dark:text-white/60"
                                            >{{ row.enterprise }}</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ HIGHLIGHTS ============ -->
            <section
                class="border-t border-black/10 py-20 sm:py-24 dark:border-white/10"
            >
                <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <div class="grid gap-4 sm:gap-5 md:grid-cols-3">
                        <article
                            v-for="(highlight, index) in highlights"
                            :key="highlight.title"
                            data-reveal
                            :data-reveal-delay="index * 0.06"
                            class="rounded-[1.75rem] border border-black/10 bg-black/[0.025] p-6 transition-colors hover:border-black/25 sm:p-8 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/25"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-2xl border border-black/10 bg-white dark:border-white/15 dark:bg-black"
                            >
                                <component
                                    :is="highlight.icon"
                                    class="size-5"
                                />
                            </span>
                            <h3
                                class="mt-6 text-xl font-semibold tracking-[-0.025em]"
                            >
                                {{ highlight.title }}
                            </h3>
                            <p
                                class="mt-2.5 text-[15px] leading-relaxed text-black/55 dark:text-white/55"
                            >
                                {{ highlight.desc }}
                            </p>
                        </article>
                    </div>
                </div>
            </section>

            <!-- ============ FAQ ============ -->
            <section
                id="faq"
                class="scroll-mt-20 border-t border-black/10 py-20 sm:py-28 dark:border-white/10"
            >
                <div
                    class="mx-auto grid w-full max-w-6xl gap-10 px-5 sm:px-8 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16"
                >
                    <div data-reveal class="lg:sticky lg:top-28 lg:self-start">
                        <p
                            class="flex items-center gap-3 text-sm font-medium text-black/55 dark:text-white/55"
                        >
                            <span
                                class="h-px w-8 bg-black/30 dark:bg-white/30"
                            ></span>
                            Got questions?
                        </p>
                        <h2
                            class="mt-5 max-w-md text-[clamp(2.25rem,4.5vw,3.75rem)] leading-[1.02] font-semibold tracking-[-0.04em]"
                        >
                            Frequently asked
                            <em
                                class="font-editorial text-[1.06em] leading-[0.9] font-normal tracking-[-0.01em]"
                                >questions.</em
                            >
                        </h2>
                        <p
                            class="mt-5 max-w-sm text-base leading-relaxed text-black/55 dark:text-white/55"
                        >
                            Straight answers about plans, billing and how your
                            data stays yours.
                        </p>
                    </div>

                    <div class="border-t border-black/10 dark:border-white/10">
                        <div
                            v-for="(faq, index) in faqs"
                            :key="faq.q"
                            data-reveal
                            :data-reveal-delay="index * 0.05"
                            class="border-b border-black/10 dark:border-white/10"
                        >
                            <details class="group">
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between gap-6 py-6"
                                >
                                    <span
                                        class="text-base font-medium tracking-[-0.01em] sm:text-lg"
                                    >
                                        {{ faq.q }}
                                    </span>
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-full border border-black/10 transition-colors group-open:border-black group-open:bg-black group-open:text-white dark:border-white/15 dark:group-open:border-white dark:group-open:bg-white dark:group-open:text-black"
                                    >
                                        <Plus
                                            class="size-4 transition-transform duration-300 group-open:rotate-45"
                                        />
                                    </span>
                                </summary>
                                <p
                                    class="max-w-xl pr-10 pb-6 text-[15px] leading-relaxed text-black/60 dark:text-white/60"
                                >
                                    {{ faq.a }}
                                </p>
                            </details>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ CTA ============ -->
            <section class="border-t border-black/10 dark:border-white/10">
                <div
                    data-reveal
                    class="mx-auto flex w-full max-w-4xl flex-col items-center px-5 py-24 text-center sm:px-8 sm:py-32"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-2xl bg-black text-white dark:bg-white dark:text-black"
                    >
                        <Lock class="size-6" :stroke-width="2" />
                    </span>

                    <h2
                        class="mx-auto mt-8 max-w-3xl text-[clamp(2.5rem,6vw,4.5rem)] leading-[0.98] font-semibold tracking-[-0.045em] text-balance"
                    >
                        Start your free
                        <em
                            class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em]"
                            >journey</em
                        >
                        today.
                    </h2>

                    <p
                        class="mx-auto mt-6 max-w-md text-base leading-relaxed text-black/60 sm:text-lg dark:text-white/60"
                    >
                        Join thousands of users already mastering their
                        finances. No commitment, no risk.
                    </p>

                    <div
                        class="mt-9 flex flex-wrap items-center justify-center gap-3"
                    >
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
                        <Link
                            v-if="!isAuthenticated"
                            :href="login()"
                            class="inline-flex h-13 items-center justify-center rounded-full border border-black/15 px-8 text-base font-medium transition-colors hover:border-black/40 hover:bg-black/[0.03] dark:border-white/20 dark:hover:border-white/45 dark:hover:bg-white/[0.05]"
                        >
                            Sign in
                        </Link>
                    </div>

                    <p
                        class="mt-4 text-xs font-medium text-black/50 dark:text-white/50"
                    >
                        No credit card required · Cancel anytime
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
                                class="flex size-9 items-center justify-center rounded-[11px] bg-white p-1.5 ring-1 ring-black/10 dark:ring-white/15"
                            >
                                <AppLogoIcon class="size-full" />
                            </span>
                            <span
                                class="text-[15px] font-semibold tracking-[-0.02em]"
                            >
                                FINORA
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
                            <li>
                                <a
                                    href="#compare"
                                    @click.prevent="goTo('#compare')"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >Compare plans</a
                                >
                            </li>
                            <li>
                                <a
                                    href="#faq"
                                    @click.prevent="goTo('#faq')"
                                    class="transition-colors hover:text-black dark:hover:text-white"
                                    >FAQ</a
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
                    <p>&copy; {{ currentYear }} FINORA. All rights reserved.</p>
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
.pricing-page {
    --ring: #000000;
}

.dark .pricing-page {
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

/* FAQ accordion */
details > summary {
    list-style: none;
}

details > summary::-webkit-details-marker {
    display: none;
}

@media (prefers-reduced-motion: reduce) {
    .hero-line {
        animation: none !important;
    }
}
</style>
