<script setup lang="ts">
import { Bot, CheckCircle2, Send, Sparkles } from 'lucide-vue-next';

const figures = [
    { label: 'Safe to save', value: '₱1,850' },
    { label: 'Left after bills', value: '₱4,100' },
    { label: 'Buffer kept', value: '₱2,250' },
];
</script>

<template>
    <section id="copilot" class="scroll-mt-20 py-16 sm:py-24">
        <div
            class="mx-auto grid w-full max-w-6xl items-center gap-10 px-5 sm:px-8 lg:grid-cols-[0.85fr_1.15fr] lg:gap-14"
        >
            <div class="max-w-md" data-reveal>
                <p
                    class="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-landing-accent uppercase"
                >
                    <Bot class="size-4" /> Financial Copilot
                </p>
                <h2
                    class="mt-4 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.02] font-semibold tracking-[-0.03em]"
                >
                    A copilot that reads
                    <em class="font-editorial font-normal italic"
                        >your numbers.</em
                    >
                </h2>
                <p
                    class="mt-4 text-[15px] leading-relaxed text-muted-foreground"
                >
                    Ask about spending, savings, bills or what-if scenarios.
                    Every answer is built from your recorded transactions first
                    - the AI never invents balances.
                </p>
                <ul class="mt-6 space-y-2.5 text-[13px] font-medium">
                    <li class="flex items-center gap-2">
                        <CheckCircle2 class="size-4 text-landing-accent" />
                        Grounded in verified backend context
                    </li>
                    <li class="flex items-center gap-2">
                        <CheckCircle2 class="size-4 text-landing-accent" />
                        Offline calculations when no AI key is set
                    </li>
                    <li class="flex items-center gap-2">
                        <CheckCircle2 class="size-4 text-landing-accent" />
                        Figures, risks and next actions in one reply
                    </li>
                </ul>
            </div>

            <div class="relative" data-reveal data-reveal-delay="0.1">
                <div
                    class="overflow-hidden rounded-[26px] border border-border/70 bg-card shadow-[0_30px_80px_-40px_rgba(0,0,0,0.4)]"
                >
                    <!-- Chat header -->
                    <div
                        class="flex items-center justify-between border-b border-border/60 px-4 py-3"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-full bg-landing-accent/10 text-landing-accent ring-1 ring-landing-accent/20"
                            >
                                <Bot class="size-4" />
                            </span>
                            <div>
                                <p class="text-xs font-bold">
                                    Financial Copilot
                                </p>
                                <p class="text-[9px] text-muted-foreground">
                                    Grounded in your recorded data
                                </p>
                            </div>
                        </div>
                        <span
                            class="rounded-full bg-muted px-2 py-0.5 text-[8px] font-bold text-muted-foreground"
                            >DEMO</span
                        >
                    </div>

                    <!-- Conversation -->
                    <div class="space-y-4 px-4 py-5 sm:px-5">
                        <div class="flex justify-end">
                            <div
                                class="max-w-[80%] rounded-[18px] rounded-br-[6px] bg-foreground px-3.5 py-2.5 text-[12px] leading-relaxed font-medium text-background"
                            >
                                Can I afford to save more this month?
                            </div>
                        </div>

                        <div class="flex gap-2.5">
                            <span
                                class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-landing-accent/10 text-landing-accent ring-1 ring-landing-accent/20"
                            >
                                <Sparkles class="size-3" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <div
                                    class="rounded-[18px] rounded-bl-[6px] bg-muted/50 px-3.5 py-3"
                                >
                                    <p
                                        class="text-[12px] leading-relaxed font-semibold"
                                    >
                                        Yes - you could put away about ₱1,850
                                        more without touching your buffer.
                                    </p>
                                    <p
                                        class="mt-1.5 text-[11px] leading-relaxed text-muted-foreground"
                                    >
                                        Your recorded income this month is
                                        ₱32,000 and bills total ₱18,400. After
                                        the ₱2,250 cash buffer and goal
                                        contributions, ₱1,850 is left.
                                    </p>
                                    <div
                                        class="mt-2.5 grid grid-cols-3 gap-px overflow-hidden rounded-xl border border-border/60 bg-border/40"
                                    >
                                        <div
                                            v-for="figure in figures"
                                            :key="figure.label"
                                            class="bg-card px-2 py-1.5"
                                        >
                                            <p
                                                class="text-[8px] font-medium text-muted-foreground"
                                            >
                                                {{ figure.label }}
                                            </p>
                                            <p
                                                class="font-mono text-[11px] font-bold"
                                            >
                                                {{ figure.value }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <a
                                        href="/copilot"
                                        class="rounded-full border border-border/60 bg-card px-2.5 py-1 text-[9px] font-semibold text-muted-foreground"
                                        >Try it in the copilot</a
                                    >
                                    <a
                                        href="/simulator"
                                        class="rounded-full border border-border/60 bg-card px-2.5 py-1 text-[9px] font-semibold text-muted-foreground"
                                        >Open my savings</a
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Composer -->
                    <div class="border-t border-border/60 px-4 py-3">
                        <div
                            class="flex items-center gap-2 rounded-full border border-border/70 bg-background py-1 pr-1 pl-3.5"
                        >
                            <span
                                class="flex-1 text-[11px] text-muted-foreground/70"
                                >Ask about your money…</span
                            >
                            <span
                                class="flex size-8 items-center justify-center rounded-full bg-foreground text-background"
                            >
                                <Send class="size-3.5" />
                            </span>
                        </div>
                    </div>
                </div>

                <p
                    class="mt-3 text-center text-[9px] font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Illustrative conversation · sample figures · educational
                    information only
                </p>
            </div>
        </div>
    </section>
</template>
