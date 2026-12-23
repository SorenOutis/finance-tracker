<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from 'lucide-vue-next';
import { home, pricing, privacy, terms } from '@/routes';

const year = new Date().getFullYear();
</script>

<template>
    <footer class="border-t border-border/60">
        <div class="mx-auto w-full max-w-6xl px-5 py-14 sm:px-8">
            <div
                class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr]"
            >
                <div class="max-w-xs">
                    <Link
                        :href="home()"
                        class="group flex items-center gap-2.5"
                        aria-label="Finance Tracker home"
                    >
                        <span
                            class="flex size-9 items-center justify-center rounded-[11px] bg-foreground text-background transition-transform duration-300 group-hover:rotate-6"
                        >
                            <ArrowUpRight class="size-4" :stroke-width="2.5" />
                        </span>
                        <span
                            class="text-[15px] font-semibold tracking-[-0.02em]"
                        >
                            Finance Tracker
                        </span>
                    </Link>
                    <p
                        class="mt-4 text-[12px] leading-relaxed text-muted-foreground"
                    >
                        Personal financial intelligence - understand your money,
                        anticipate what's coming, and decide with confidence.
                    </p>
                </div>

                <div>
                    <h2
                        class="text-[10px] font-bold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Explore
                    </h2>
                    <ul class="mt-4 space-y-2.5 text-[13px] font-medium">
                        <li>
                            <a
                                href="#features"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >Features</a
                            >
                        </li>
                        <li>
                            <a
                                href="#intelligence"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >Intelligence</a
                            >
                        </li>
                        <li>
                            <a
                                href="#how-it-works"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >How it works</a
                            >
                        </li>
                        <li>
                            <Link
                                :href="pricing()"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >Pricing</Link
                            >
                        </li>
                    </ul>
                </div>

                <div>
                    <h2
                        class="text-[10px] font-bold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Legal
                    </h2>
                    <ul class="mt-4 space-y-2.5 text-[13px] font-medium">
                        <li>
                            <Link
                                :href="privacy()"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >Privacy policy</Link
                            >
                        </li>
                        <li>
                            <Link
                                :href="terms()"
                                class="text-foreground/70 transition-colors hover:text-foreground"
                                >Terms of service</Link
                            >
                        </li>
                    </ul>
                </div>
            </div>

            <div
                class="mt-12 flex flex-col items-start justify-between gap-2 border-t border-border/60 pt-6 text-[11px] text-muted-foreground sm:flex-row sm:items-center"
            >
                <p>© {{ year }} Finance Tracker. All rights reserved.</p>
                <p>Made for clearer financial decisions.</p>
            </div>
        </div>
    </footer>
</template>
