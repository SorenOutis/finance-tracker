<script setup lang="ts">
import {
    AlertTriangle,
    CalendarClock,
    LineChart,
    ShieldCheck,
} from 'lucide-vue-next';
</script>

<template>
    <section id="forecast" class="scroll-mt-20 py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="max-w-2xl" data-reveal>
                <p
                    class="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-landing-accent uppercase"
                >
                    <LineChart class="size-4" /> Predictive Cash Flow
                </p>
                <h2
                    class="mt-4 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.02] font-semibold tracking-[-0.03em]"
                >
                    Know what's coming,
                    <em class="font-editorial font-normal italic"
                        >before it does.</em
                    >
                </h2>
                <p
                    class="mt-4 text-[15px] leading-relaxed text-muted-foreground"
                >
                    Your balance is projected from scheduled bills, payday
                    dates, and your real trailing spending - with confidence
                    labels and visible assumptions, never false certainty.
                </p>
            </div>

            <div
                class="mt-10 overflow-hidden rounded-[26px] border border-border/70 bg-card shadow-sm"
                data-reveal
                data-reveal-delay="0.1"
            >
                <!-- Card header -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-4"
                >
                    <div>
                        <p class="text-sm font-bold">
                            30-day cash flow forecast
                        </p>
                        <p class="text-[10px] text-muted-foreground">
                            Started from your wallet balance · estimates only
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-landing-accent/10 px-2.5 py-1 text-[10px] font-bold text-landing-accent"
                        >
                            <ShieldCheck class="size-3" /> High confidence
                        </span>
                        <span
                            class="rounded-full border border-border/60 px-2.5 py-1 text-[10px] font-semibold text-muted-foreground"
                            >30 days</span
                        >
                    </div>
                </div>

                <!-- Chart -->
                <div class="px-3 pt-5 pb-2 sm:px-5">
                    <svg
                        viewBox="0 0 640 220"
                        class="w-full"
                        role="img"
                        aria-label="Illustrative forecast chart: a solid historical balance line followed by a dashed projection that dips before payday and recovers"
                    >
                        <defs>
                            <linearGradient
                                id="forecast-area"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="currentColor"
                                    stop-opacity="0.14"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="currentColor"
                                    stop-opacity="0"
                                />
                            </linearGradient>
                        </defs>

                        <!-- Grid -->
                        <g
                            class="text-border/60"
                            stroke="currentColor"
                            stroke-width="1"
                        >
                            <line
                                x1="20"
                                y1="50"
                                x2="620"
                                y2="50"
                                stroke-dasharray="3 6"
                            />
                            <line
                                x1="20"
                                y1="110"
                                x2="620"
                                y2="110"
                                stroke-dasharray="3 6"
                            />
                            <line
                                x1="20"
                                y1="170"
                                x2="620"
                                y2="170"
                                stroke-dasharray="3 6"
                            />
                        </g>

                        <!-- Projection area -->
                        <path
                            d="M300 118 C 330 132, 360 152, 400 166 S 460 186, 500 170 S 560 122, 620 106 L 620 200 L 300 200 Z"
                            fill="url(#forecast-area)"
                            class="text-landing-accent"
                        />

                        <!-- Historical line -->
                        <path
                            d="M20 122 C 60 112, 90 96, 130 106 S 190 142, 230 132 S 270 112, 300 118"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            class="text-foreground"
                        />

                        <!-- Projected line -->
                        <path
                            d="M300 118 C 330 132, 360 152, 400 166 S 460 186, 500 170 S 560 122, 620 106"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            stroke-dasharray="6 5"
                            class="text-landing-accent"
                            data-draw-line
                        />

                        <!-- Today marker -->
                        <line
                            x1="300"
                            y1="30"
                            x2="300"
                            y2="200"
                            class="text-border"
                            stroke="currentColor"
                            stroke-dasharray="2 4"
                        />
                        <text
                            x="300"
                            y="22"
                            text-anchor="middle"
                            class="fill-muted-foreground text-[9px] font-semibold"
                        >
                            TODAY
                        </text>

                        <!-- Payday marker -->
                        <g class="text-landing-accent">
                            <circle
                                cx="500"
                                cy="170"
                                r="5"
                                fill="currentColor"
                            />
                            <circle
                                cx="500"
                                cy="170"
                                r="9"
                                fill="currentColor"
                                opacity="0.18"
                            />
                            <text
                                x="500"
                                y="154"
                                text-anchor="middle"
                                class="fill-current text-[9px] font-bold"
                            >
                                PAYDAY
                            </text>
                        </g>

                        <!-- Expense marker -->
                        <g class="text-muted-foreground">
                            <circle
                                cx="400"
                                cy="166"
                                r="4"
                                fill="currentColor"
                            />
                            <text
                                x="400"
                                y="152"
                                text-anchor="middle"
                                class="fill-current text-[9px] font-semibold"
                            >
                                RENT
                            </text>
                        </g>

                        <!-- Low balance callout -->
                        <g>
                            <rect
                                x="418"
                                y="186"
                                width="118"
                                height="20"
                                rx="10"
                                class="fill-card stroke-border"
                                stroke-width="1"
                            />
                            <circle
                                cx="430"
                                cy="196"
                                r="4"
                                class="fill-destructive"
                            />
                            <text
                                x="440"
                                y="199"
                                class="fill-foreground text-[9px] font-semibold"
                            >
                                Low: ₱2,150 · Dec 29
                            </text>
                        </g>
                    </svg>
                </div>

                <!-- Legend + stats -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 px-5 py-3.5"
                >
                    <div
                        class="flex flex-wrap items-center gap-4 text-[10px] font-medium text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-0.5 w-4 rounded bg-foreground"
                            ></span>
                            Recorded balance
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span
                                class="h-0.5 w-4 rounded border-t border-dashed border-landing-accent"
                            ></span>
                            Projected
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CalendarClock class="size-3" /> Payday
                        </span>
                    </div>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-destructive/10 px-2 py-0.5 text-[9px] font-bold text-destructive"
                    >
                        <AlertTriangle class="size-3" /> Balance may dip below
                        your buffer
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
