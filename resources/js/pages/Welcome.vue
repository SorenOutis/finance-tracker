<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { ArrowRight, Check } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import CapabilityStrip from '@/components/landing/CapabilityStrip.vue';
import CopilotShowcase from '@/components/landing/CopilotShowcase.vue';
import CoreFeatures from '@/components/landing/CoreFeatures.vue';
import ForecastShowcase from '@/components/landing/ForecastShowcase.vue';
import HeroSection from '@/components/landing/HeroSection.vue';
import InteractiveDemo from '@/components/landing/InteractiveDemo.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingNavbar from '@/components/landing/LandingNavbar.vue';
import PrivacySection from '@/components/landing/PrivacySection.vue';
import SimulatorShowcase from '@/components/landing/SimulatorShowcase.vue';
import SpendingIntelligenceShowcase from '@/components/landing/SpendingIntelligenceShowcase.vue';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, login } from '@/routes';
import { absoluteUrl } from '@/utils/url';

useSmoothScroll();

const page = usePage();
const appUrl = computed(() => (page.props.appUrl as string) || '');
const isAuthenticated = computed(() => !!(page.props.auth as any)?.user);
const siteUrl = computed(() => absoluteUrl('/', appUrl.value));

// The Inertia title callback appends the app name, so keep this suffix-free.
const pageTitle = 'Personal Financial Intelligence';
const ogTitle = 'Finance Tracker — Personal Financial Intelligence';
const pageDescription =
    "Understand your finances, anticipate what's coming, and make more informed decisions with a financial copilot, predictive cash flow, spending intelligence, and a what-if simulator.";

const ldWebsite = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'Finance Tracker',
        url: siteUrl.value,
        description: pageDescription,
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
        description: 'A few simple questions and your first wallet is ready.',
    },
    {
        number: '03',
        title: 'See your full picture',
        description:
            'Add income and expenses. Get insights, forecasts and a copilot that knows your numbers.',
    },
];

let animationContext: gsap.Context | null = null;
let motionMedia: gsap.MatchMedia | null = null;

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

onMounted(() => {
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
                    scrollTrigger: {
                        trigger: path,
                        start: 'top 88%',
                        once: true,
                    },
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
    animationContext?.revert();
    motionMedia?.revert();
});
</script>

<template>
    <Head :title="pageTitle">
        <meta name="description" :content="pageDescription" />
        <meta
            name="keywords"
            content="personal finance, financial intelligence, budgeting app, expense tracker, cash flow forecast, financial copilot, spending insights, what-if simulator"
        />
        <link rel="canonical" :href="absoluteUrl('/', appUrl)" />

        <meta property="og:title" :content="ogTitle" />
        <meta property="og:description" :content="pageDescription" />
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
        class="landing min-h-screen overflow-x-hidden bg-background text-foreground"
    >
        <a
            href="#main"
            class="sr-only z-[60] rounded-full bg-foreground px-5 py-3 text-sm font-medium text-background focus:not-sr-only focus:fixed focus:top-4 focus:left-4"
        >
            Skip to content
        </a>

        <LandingNavbar :is-authenticated="isAuthenticated" />

        <main id="main">
            <HeroSection :is-authenticated="isAuthenticated" />

            <CapabilityStrip />

            <CopilotShowcase />

            <ForecastShowcase />

            <SpendingIntelligenceShowcase />

            <SimulatorShowcase />

            <CoreFeatures />

            <!-- How it works -->
            <section id="how-it-works" class="scroll-mt-20 py-16 sm:py-24">
                <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <div class="max-w-2xl" data-reveal>
                        <p
                            class="text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            How it works
                        </p>
                        <h2
                            class="mt-3 text-2xl font-semibold tracking-[-0.02em] sm:text-3xl"
                        >
                            From sign-in to clarity in minutes
                        </h2>
                    </div>

                    <div class="mt-8 grid gap-3 sm:grid-cols-3">
                        <div
                            v-for="(step, index) in steps"
                            :key="step.number"
                            class="rounded-2xl border border-border/60 bg-card p-5"
                            data-reveal
                            :data-reveal-delay="index * 0.06"
                        >
                            <p
                                class="font-mono text-[11px] font-bold text-landing-accent"
                            >
                                {{ step.number }}
                            </p>
                            <h3 class="mt-3 text-[15px] font-semibold">
                                {{ step.title }}
                            </h3>
                            <p
                                class="mt-1.5 text-[12px] leading-relaxed text-muted-foreground"
                            >
                                {{ step.description }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <InteractiveDemo />

            <PrivacySection />

            <!-- Final CTA -->
            <section class="py-20 sm:py-28">
                <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <div
                        class="relative overflow-hidden rounded-[32px] border border-border/70 bg-card px-6 py-16 text-center sm:px-12 sm:py-20"
                        data-reveal
                    >
                        <span
                            aria-hidden="true"
                            class="pointer-events-none absolute -top-10 left-1/2 -translate-x-1/2 font-editorial text-[16rem] leading-none text-foreground/[0.04] italic select-none"
                        >
                            &amp;
                        </span>
                        <h2
                            class="relative mx-auto max-w-xl text-[clamp(2rem,4.6vw,3.4rem)] leading-[1.02] font-semibold tracking-[-0.035em]"
                        >
                            Take control of
                            <em class="font-editorial font-normal italic"
                                >what comes next.</em
                            >
                        </h2>
                        <p
                            class="relative mx-auto mt-4 max-w-md text-[14px] leading-relaxed text-muted-foreground"
                        >
                            Start free with Google or GitHub and see your own
                            numbers the way they deserve to be seen.
                        </p>
                        <div
                            class="relative mt-8 flex flex-wrap justify-center gap-3"
                        >
                            <Link
                                :href="isAuthenticated ? dashboard() : login()"
                                class="group inline-flex h-12 items-center justify-center gap-2 rounded-full bg-foreground px-7 text-sm font-medium text-background transition-all hover:opacity-90 active:scale-[0.97]"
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
                        <ul
                            class="relative mt-6 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-[12px] font-medium text-muted-foreground"
                        >
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                Free to start
                            </li>
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                AI optional
                            </li>
                            <li class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" :stroke-width="2.5" />
                                Your data stays yours
                            </li>
                        </ul>
                    </div>
                </div>
            </section>
        </main>

        <LandingFooter />
    </div>
</template>

<style scoped>
/* Match the Pricing/legal pages: crisp white type in dark mode instead of the
   app's warm cream, while keeping the shared design tokens elsewhere. */
.dark .landing {
    --foreground: #ffffff;
    --card-foreground: #ffffff;
    --popover-foreground: #ffffff;
    --muted-foreground: #a1a1aa;
    --primary: #ffffff;
    --primary-foreground: #0a0a0a;
    --secondary-foreground: #ffffff;
    --accent-foreground: #ffffff;
}

.landing :deep(::selection) {
    background: var(--foreground);
    color: var(--background);
}
</style>
