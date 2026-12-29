<script setup lang="ts">
import {
    AlertTriangle,
    ArrowRight,
    Lightbulb,
    PieChart,
    RefreshCw,
} from 'lucide-vue-next';

const categories = [
    { label: 'Essentials', amount: '₱21,400', percent: 42 },
    { label: 'Lifestyle', amount: '₱15,800', percent: 31 },
    { label: 'Savings', amount: '₱13,800', percent: 27 },
];

const recurring = [
    { name: 'Rent', amount: '₱18,000' },
    { name: 'Internet', amount: '₱1,499' },
    { name: 'Streaming', amount: '₱549' },
];
</script>

<template>
    <section id="spending" class="scroll-mt-20 py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="max-w-2xl" data-reveal>
                <p
                    class="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-landing-accent uppercase"
                >
                    <PieChart class="size-4" /> Spending Intelligence
                </p>
                <h2
                    class="mt-4 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.02] font-semibold tracking-[-0.03em]"
                >
                    See where it goes,
                    <em class="font-editorial font-normal italic"
                        >not just what you spent.</em
                    >
                </h2>
            </div>

            <div class="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <!-- Category analysis -->
                <div
                    class="rounded-2xl border border-border/60 bg-card p-5 sm:col-span-2 lg:col-span-1 lg:row-span-2"
                    data-reveal
                >
                    <p class="text-xs font-bold">By category</p>
                    <p class="text-[10px] text-muted-foreground">
                        December 2026
                    </p>
                    <div class="mt-4 space-y-4">
                        <div
                            v-for="category in categories"
                            :key="category.label"
                        >
                            <div class="flex items-baseline justify-between">
                                <span class="text-[11px] font-semibold">{{
                                    category.label
                                }}</span>
                                <span class="font-mono text-[11px] font-bold">{{
                                    category.amount
                                }}</span>
                            </div>
                            <div
                                class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-landing-accent"
                                    :style="{ width: category.percent + '%' }"
                                    data-grow-bar-x
                                ></div>
                            </div>
                            <p class="mt-1 text-[9px] text-muted-foreground">
                                {{ category.percent }}% of spending
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Unusual spending -->
                <div
                    class="rounded-2xl border border-amber-500/30 bg-amber-500/[0.06] p-5"
                    data-reveal
                    data-reveal-delay="0.05"
                >
                    <p
                        class="flex items-center gap-1.5 text-[10px] font-bold tracking-wide text-amber-600 uppercase dark:text-amber-400"
                    >
                        <AlertTriangle class="size-3.5" /> Unusual spending
                    </p>
                    <p class="mt-2 text-[13px] leading-snug font-semibold">
                        Dining is 32% above your 3-month average
                    </p>
                    <p class="mt-1 text-[11px] text-muted-foreground">
                        ₱4,820 this month vs ₱3,650 typical.
                    </p>
                </div>

                <!-- Budget warning -->
                <div
                    class="rounded-2xl border border-border/60 bg-card p-5"
                    data-reveal
                >
                    <p
                        class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        Budget watch
                    </p>
                    <p
                        class="mt-2 flex items-baseline justify-between text-[13px] font-semibold"
                    >
                        <span>Groceries</span>
                        <span class="text-destructive">82% used</span>
                    </p>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full w-[82%] rounded-full bg-destructive/80"
                        ></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-muted-foreground">
                        ₱4,100 of ₱5,000 · ₱900 left
                    </p>
                </div>

                <!-- Recurring detection -->
                <div
                    class="rounded-2xl border border-border/60 bg-card p-5"
                    data-reveal
                >
                    <p
                        class="flex items-center gap-1.5 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        <RefreshCw class="size-3" /> Recurring detected
                    </p>
                    <div class="mt-2 space-y-1.5">
                        <div
                            v-for="item in recurring"
                            :key="item.name"
                            class="flex items-center justify-between rounded-lg bg-muted/50 px-2.5 py-1.5 text-[11px]"
                        >
                            <span class="font-medium">{{ item.name }}</span>
                            <span class="font-mono font-semibold">{{
                                item.amount
                            }}</span>
                        </div>
                    </div>
                </div>

                <!-- Savings opportunity -->
                <div
                    class="rounded-2xl border border-landing-accent/25 bg-landing-accent/[0.06] p-5 sm:col-span-2 lg:col-span-1"
                    data-reveal
                    data-reveal-delay="0.05"
                >
                    <p
                        class="flex items-center gap-1.5 text-[10px] font-bold tracking-wide text-landing-accent uppercase"
                    >
                        <Lightbulb class="size-3.5" /> Savings opportunity
                    </p>
                    <p class="mt-2 text-[13px] leading-snug font-semibold">
                        Cut Dining by 10% and keep ₱320 more per month
                    </p>
                    <p
                        class="mt-1 flex items-center gap-1 text-[11px] font-medium text-landing-accent"
                    >
                        <a href="/simulator" class="flex items-center gap-1"
                            >Try it in the simulator <ArrowRight class="size-3"
                        /></a>
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
