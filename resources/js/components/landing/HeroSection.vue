<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowRight,
    ArrowUpRight,
    Check,
    Lightbulb,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import { useSmoothScroll } from '@/composables/useSmoothScroll';
import { dashboard, login } from '@/routes';

type Props = {
    isAuthenticated: boolean;
};

defineProps<Props>();

const { lenis } = useSmoothScroll();

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const explore = () => {
    const target = document.querySelector<HTMLElement>('#intelligence');
    if (!target) {
        return;
    }
    if (lenis.value && !prefersReducedMotion()) {
        lenis.value.scrollTo(target, { duration: 1.2 });
    } else {
        target.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }
};
</script>

<template>
    <section
        class="hero relative overflow-hidden pt-28 pb-16 sm:pt-36 sm:pb-24 lg:pt-40 lg:pb-28"
    >
        <!-- Decorative background mark -->
        <span
            aria-hidden="true"
            class="pointer-events-none absolute top-24 right-[-3rem] hidden font-editorial text-[28rem] leading-[0.65] text-foreground/[0.035] italic select-none lg:block"
        >
            &amp;
        </span>

        <div
            class="relative z-10 mx-auto grid w-full max-w-6xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-[1.04fr_0.96fr] lg:gap-10"
        >
            <!-- Copy -->
            <div class="max-w-xl">
                <p
                    class="animate-fade-up flex items-center gap-3 text-sm font-medium text-muted-foreground"
                >
                    <span class="h-px w-8 bg-border"></span>
                    Personal Financial Intelligence
                </p>

                <h1
                    class="mt-6 text-[clamp(2.75rem,6.4vw,5.25rem)] leading-[0.94] font-semibold tracking-[-0.045em]"
                >
                    <span class="line-mask">
                        <span class="hero-line">Know your money.</span>
                    </span>
                    <span class="line-mask">
                        <span class="hero-line" style="animation-delay: 0.12s">
                            Know
                            <em
                                class="font-editorial text-[1.06em] leading-[0.85] font-normal tracking-[-0.01em] italic"
                            >
                                what's next.
                            </em>
                        </span>
                    </span>
                </h1>

                <p
                    class="animate-fade-up stagger-2 mt-7 max-w-md text-base leading-relaxed text-muted-foreground sm:text-lg"
                >
                    Understand your finances, anticipate what's coming, and make
                    more informed decisions with financial intelligence powered
                    by your actual financial data.
                </p>

                <div
                    class="animate-fade-up stagger-3 mt-9 flex flex-wrap items-center gap-3"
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
                    <button
                        type="button"
                        class="group inline-flex h-12 items-center justify-center gap-2 rounded-full border border-border px-6 text-sm font-medium transition-colors hover:border-foreground/40 hover:bg-accent"
                        @click="explore"
                    >
                        Explore the platform
                        <ArrowDown
                            class="size-4 text-muted-foreground transition-transform duration-300 group-hover:translate-y-0.5"
                        />
                    </button>
                </div>

                <ul
                    class="animate-fade-up stagger-4 mt-9 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px] font-medium text-muted-foreground"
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

            <!-- Product preview (illustrative) -->
            <div class="stage relative mx-auto w-full max-w-md lg:max-w-none">
                <div
                    class="hero-device-tilt relative rounded-[26px] border border-border/70 bg-card p-3 shadow-[0_30px_80px_-30px_rgba(0,0,0,0.35)] sm:p-4"
                    data-reveal
                >
                    <div
                        class="rounded-[18px] border border-border/60 bg-background p-4 sm:p-5"
                    >
                        <!-- Window chrome -->
                        <div class="mb-4 flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="size-2 rounded-full bg-border"
                                ></span>
                                <span
                                    class="size-2 rounded-full bg-border"
                                ></span>
                                <span
                                    class="size-2 rounded-full bg-border"
                                ></span>
                            </div>
                            <span
                                class="text-[9px] font-semibold tracking-wide text-muted-foreground uppercase"
                                >Overview</span
                            >
                            <span
                                class="flex size-5 items-center justify-center rounded-full bg-foreground text-[8px] font-bold text-background"
                                >A</span
                            >
                        </div>

                        <!-- Net worth -->
                        <p
                            class="text-[10px] font-medium text-muted-foreground"
                        >
                            Net worth
                        </p>
                        <div class="mt-0.5 flex items-baseline gap-2">
                            <p
                                class="font-mono text-2xl font-bold tracking-tight sm:text-[28px]"
                            >
                                ₱248,320
                            </p>
                            <span
                                class="inline-flex items-center gap-0.5 rounded-full bg-landing-accent/10 px-1.5 py-0.5 text-[9px] font-bold text-landing-accent"
                            >
                                <TrendingUp class="size-2.5" />+4.8%
                            </span>
                        </div>

                        <!-- Stat tiles -->
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <div
                                class="rounded-xl border border-border/60 bg-card px-3 py-2"
                            >
                                <p
                                    class="text-[9px] font-medium text-muted-foreground"
                                >
                                    Projected balance
                                </p>
                                <p class="font-mono text-[13px] font-bold">
                                    ₱241,900
                                </p>
                                <p class="text-[8px] text-muted-foreground">
                                    in 30 days
                                </p>
                            </div>
                            <div
                                class="rounded-xl border border-border/60 bg-card px-3 py-2"
                            >
                                <p
                                    class="text-[9px] font-medium text-muted-foreground"
                                >
                                    Safe to spend
                                </p>
                                <p class="font-mono text-[13px] font-bold">
                                    ₱12,450
                                </p>
                                <p class="text-[8px] text-muted-foreground">
                                    before payday
                                </p>
                            </div>
                        </div>

                        <!-- Cash flow sparkline -->
                        <div
                            class="mt-3 rounded-xl border border-border/60 bg-card p-3"
                        >
                            <div class="flex items-center justify-between">
                                <p
                                    class="text-[9px] font-semibold text-muted-foreground"
                                >
                                    Cash flow · 30 days
                                </p>
                                <p
                                    class="text-[8px] font-medium text-landing-accent"
                                >
                                    on track
                                </p>
                            </div>
                            <svg
                                viewBox="0 0 300 64"
                                class="mt-1.5 w-full"
                                role="img"
                                aria-label="Illustrative cash flow chart showing a balance dipping mid-month and recovering after payday"
                            >
                                <defs>
                                    <linearGradient
                                        id="hero-area"
                                        x1="0"
                                        y1="0"
                                        x2="0"
                                        y2="1"
                                    >
                                        <stop
                                            offset="0%"
                                            stop-color="currentColor"
                                            stop-opacity="0.18"
                                        />
                                        <stop
                                            offset="100%"
                                            stop-color="currentColor"
                                            stop-opacity="0"
                                        />
                                    </linearGradient>
                                </defs>
                                <path
                                    d="M0 18 C 28 22, 44 34, 62 38 S 96 30, 118 44 S 152 56, 176 48 S 208 20, 234 24 S 272 14, 300 10 L 300 64 L 0 64 Z"
                                    fill="url(#hero-area)"
                                    class="text-landing-accent"
                                />
                                <path
                                    d="M0 18 C 28 22, 44 34, 62 38 S 96 30, 118 44 S 152 56, 176 48 S 208 20, 234 24 S 272 14, 300 10"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    class="text-landing-accent"
                                />
                                <path
                                    d="M176 48 S 208 20, 234 24 S 272 14, 300 10"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-dasharray="4 4"
                                    stroke-linecap="round"
                                    class="text-landing-accent/50"
                                />
                                <circle
                                    cx="176"
                                    cy="48"
                                    r="3"
                                    class="fill-landing-accent"
                                />
                            </svg>
                        </div>

                        <!-- Obligations + income -->
                        <div class="mt-3 grid gap-1.5">
                            <div
                                class="flex items-center justify-between rounded-xl bg-muted/40 px-3 py-2"
                            >
                                <span
                                    class="flex items-center gap-1.5 text-[10px] font-medium"
                                >
                                    <Wallet
                                        class="size-3 text-muted-foreground"
                                    />
                                    Rent · Dec 28
                                </span>
                                <span class="font-mono text-[10px] font-bold"
                                    >-₱18,000</span
                                >
                            </div>
                            <div
                                class="flex items-center justify-between rounded-xl bg-muted/40 px-3 py-2"
                            >
                                <span
                                    class="flex items-center gap-1.5 text-[10px] font-medium"
                                >
                                    <ArrowUpRight
                                        class="size-3 text-landing-accent"
                                    />
                                    Salary · Jan 5
                                </span>
                                <span
                                    class="font-mono text-[10px] font-bold text-landing-accent"
                                    >+₱32,000</span
                                >
                            </div>
                        </div>

                        <!-- Insight card -->
                        <div
                            class="mt-3 flex items-start gap-2 rounded-xl border border-landing-accent/25 bg-landing-accent/[0.06] px-3 py-2"
                        >
                            <Lightbulb
                                class="mt-0.5 size-3.5 shrink-0 text-landing-accent"
                            />
                            <p class="text-[9px] leading-snug text-foreground">
                                Dining is 32% above your 3-month average. A ₱500
                                cap would keep your forecast positive.
                            </p>
                        </div>
                    </div>

                    <p
                        class="mt-2.5 text-center text-[8px] font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Illustrative preview · demo data
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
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

.stage {
    perspective: 1800px;
}

.hero-device-tilt {
    transform-style: preserve-3d;
}

@media (min-width: 1024px) {
    .hero-device-tilt {
        transform: rotateY(-10deg) rotateX(3deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .hero-line {
        animation: none !important;
    }
}
</style>
