<script setup lang="ts">
import { computed, ref } from 'vue';

const monthlySavings = ref(2000);
const months = ref(12);
const periodOptions = [6, 12, 24];

const total = computed(() => monthlySavings.value * months.value);

const format = (value: number) =>
    new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        maximumFractionDigits: 0,
    }).format(value);

const maxBar = computed(() => 10000 * 24);
const barPercent = computed(() =>
    Math.min(100, (total.value / maxBar.value) * 100),
);
</script>

<template>
    <section id="demo" class="scroll-mt-20 py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div
                class="overflow-hidden rounded-[28px] border border-border/70 bg-card shadow-sm"
                data-reveal
            >
                <div class="grid gap-0 md:grid-cols-[1fr_0.9fr]">
                    <div class="p-6 sm:p-8">
                        <p
                            class="text-xs font-semibold tracking-[0.14em] text-landing-accent uppercase"
                        >
                            Try it
                        </p>
                        <h2
                            class="mt-3 text-2xl font-semibold tracking-[-0.02em]"
                        >
                            How fast could your savings grow?
                        </h2>
                        <p class="mt-2 text-[13px] text-muted-foreground">
                            Adjust how much you put aside each month. Nothing is
                            sent to a server - this demo calculates in your
                            browser.
                        </p>

                        <div class="mt-7">
                            <div class="flex items-baseline justify-between">
                                <label
                                    for="demo-savings"
                                    class="text-[11px] font-semibold text-muted-foreground"
                                    >Monthly savings</label
                                >
                                <span class="font-mono text-sm font-bold">{{
                                    format(monthlySavings)
                                }}</span>
                            </div>
                            <input
                                id="demo-savings"
                                v-model.number="monthlySavings"
                                type="range"
                                min="500"
                                max="10000"
                                step="100"
                                class="demo-range mt-3 w-full"
                                aria-valuetext="Monthly savings amount"
                            />
                            <div
                                class="mt-1 flex justify-between text-[9px] font-medium text-muted-foreground"
                            >
                                <span>₱500</span>
                                <span>₱10,000</span>
                            </div>
                        </div>

                        <div class="mt-6">
                            <p
                                class="text-[11px] font-semibold text-muted-foreground"
                            >
                                Time period
                            </p>
                            <div
                                class="mt-2 inline-flex rounded-full border border-border/70 bg-muted/40 p-0.5"
                                role="group"
                                aria-label="Time period"
                            >
                                <button
                                    v-for="option in periodOptions"
                                    :key="option"
                                    type="button"
                                    class="rounded-full px-4 py-1.5 text-[11px] font-semibold transition-colors"
                                    :class="
                                        months === option
                                            ? 'bg-card text-foreground shadow-sm ring-1 ring-border/60'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    :aria-pressed="months === option"
                                    @click="months = option"
                                >
                                    {{ option }} months
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex flex-col justify-center border-t border-border/60 bg-muted/25 p-6 sm:p-8 md:border-t-0 md:border-l"
                    >
                        <p
                            class="text-[11px] font-medium text-muted-foreground"
                        >
                            Potential accumulated savings
                        </p>
                        <p
                            class="mt-1 font-mono text-4xl font-bold tracking-tight transition-all duration-300 sm:text-5xl"
                        >
                            {{ format(total) }}
                        </p>
                        <p class="mt-1 text-[11px] text-muted-foreground">
                            {{ format(monthlySavings) }} × {{ months }} months
                        </p>

                        <div
                            class="mt-6 h-2 overflow-hidden rounded-full bg-border/60"
                        >
                            <div
                                class="h-full rounded-full bg-landing-accent transition-[width] duration-300"
                                :style="{ width: barPercent + '%' }"
                            ></div>
                        </div>

                        <p
                            class="mt-5 text-[10px] leading-relaxed text-muted-foreground"
                        >
                            Illustrative only - a simple sum with no investment
                            returns or interest assumed. Not financial advice.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.demo-range {
    appearance: none;
    height: 6px;
    border-radius: 999px;
    background: var(--border);
    outline: none;
}

.demo-range::-webkit-slider-thumb {
    appearance: none;
    width: 20px;
    height: 20px;
    border-radius: 999px;
    background: var(--foreground);
    border: 3px solid var(--background);
    box-shadow: 0 1px 4px rgb(0 0 0 / 0.25);
    cursor: pointer;
}

.demo-range::-moz-range-thumb {
    width: 20px;
    height: 20px;
    border-radius: 999px;
    background: var(--foreground);
    border: 3px solid var(--background);
    cursor: pointer;
}

.demo-range:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 4px;
}
</style>
