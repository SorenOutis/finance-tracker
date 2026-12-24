<script setup lang="ts">
import { ArrowRight, SlidersHorizontal } from 'lucide-vue-next';

const months = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
const baseline = [100, 96, 92, 90, 87, 84, 82, 80, 78, 77, 76, 75, 74];
const scenario = [100, 98, 96, 95, 93, 92, 91, 90, 90, 89, 89, 88, 88];
</script>

<template>
    <section id="simulator" class="scroll-mt-20 py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div
                class="grid items-center gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:gap-14"
            >
                <div class="max-w-md" data-reveal>
                    <p
                        class="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-landing-accent uppercase"
                    >
                        <SlidersHorizontal class="size-4" /> Financial Scenario
                        Simulator
                    </p>
                    <h2
                        class="mt-4 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.02] font-semibold tracking-[-0.03em]"
                    >
                        What if you
                        <em class="font-editorial font-normal italic"
                            >saved more?</em
                        >
                    </h2>
                    <p
                        class="mt-4 text-[15px] leading-relaxed text-muted-foreground"
                    >
                        Compare your baseline against a hypothetical decision -
                        extra savings, a category cut, a one-time purchase - and
                        see the difference before you commit. Simulations never
                        modify your records.
                    </p>
                    <a
                        href="/simulator"
                        class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-foreground underline-offset-4 hover:underline"
                    >
                        Open the simulator <ArrowRight class="size-4" />
                    </a>
                </div>

                <div
                    class="rounded-[26px] border border-border/70 bg-card p-5 shadow-sm sm:p-6"
                    data-reveal
                    data-reveal-delay="0.1"
                >
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-bold">12-month projection</p>
                        <span
                            class="rounded-full bg-muted px-2 py-0.5 text-[9px] font-bold text-muted-foreground"
                            >HYPOTHETICAL</span
                        >
                    </div>

                    <!-- Comparison bars -->
                    <div class="mt-5 flex h-36 items-end gap-1.5">
                        <div
                            v-for="(month, index) in months"
                            :key="month"
                            class="flex h-full flex-1 items-end justify-center gap-[2px]"
                        >
                            <div
                                class="w-1/2 rounded-t-sm bg-muted-foreground/25"
                                :style="{ height: baseline[index] + '%' }"
                            ></div>
                            <div
                                class="w-1/2 rounded-t-sm bg-landing-accent"
                                :style="{ height: scenario[index] + '%' }"
                                data-grow-bar
                            ></div>
                        </div>
                    </div>

                    <div
                        class="mt-2 flex items-center justify-between text-[9px] font-medium text-muted-foreground"
                    >
                        <span>Today</span>
                        <span>+12 months</span>
                    </div>

                    <div
                        class="mt-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border/60 bg-border/40"
                    >
                        <div class="bg-card px-3 py-2.5">
                            <p
                                class="flex items-center gap-1.5 text-[9px] font-medium text-muted-foreground"
                            >
                                <span
                                    class="size-2 rounded-sm bg-muted-foreground/25"
                                ></span>
                                Baseline
                            </p>
                            <p class="mt-0.5 font-mono text-sm font-bold">
                                ₱41,200
                            </p>
                        </div>
                        <div class="bg-card px-3 py-2.5">
                            <p
                                class="flex items-center gap-1.5 text-[9px] font-medium text-muted-foreground"
                            >
                                <span
                                    class="size-2 rounded-sm bg-landing-accent"
                                ></span>
                                Save +₱2,000/mo
                            </p>
                            <p
                                class="mt-0.5 font-mono text-sm font-bold text-landing-accent"
                            >
                                ₱65,200
                            </p>
                        </div>
                    </div>
                    <p class="mt-2 text-[10px] text-muted-foreground">
                        Difference of
                        <span class="font-semibold text-foreground"
                            >₱24,000</span
                        >
                        and
                        <span class="font-semibold text-foreground"
                            >3 fewer</span
                        >
                        negative months.
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
