<script setup lang="ts">
import {
    CalendarClock,
    CreditCard,
    Download,
    Globe,
    PiggyBank,
    Receipt,
    Target,
    Wallet,
} from 'lucide-vue-next';

const features = [
    { label: 'Wallets & accounts', icon: Wallet },
    { label: 'Income & expenses', icon: Receipt },
    { label: 'Transactions', icon: CreditCard },
    { label: 'Budgets', icon: PiggyBank },
    { label: 'Savings goals', icon: Target },
    { label: 'Recurring bills', icon: CalendarClock },
    { label: 'Reports & exports', icon: Download },
    { label: 'Multi-currency', icon: Globe },
];
</script>

<template>
    <section id="features" class="scroll-mt-20 py-16 sm:py-24">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="max-w-2xl" data-reveal>
                <p
                    class="text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                >
                    The foundation
                </p>
                <h2
                    class="mt-3 text-2xl font-semibold tracking-[-0.02em] sm:text-3xl"
                >
                    Everything else your money needs
                </h2>
                <p class="mt-2 text-[13px] text-muted-foreground">
                    Day-to-day tracking stays simple, so the intelligence above
                    has clean data to work with.
                </p>
            </div>

            <div class="mt-8 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div
                    v-for="(feature, index) in features"
                    :key="feature.label"
                    class="flex items-center gap-2.5 rounded-xl border border-border/60 bg-card px-3.5 py-3"
                    data-reveal
                    :data-reveal-delay="index * 0.03"
                >
                    <component
                        :is="feature.icon"
                        class="size-4 shrink-0 text-muted-foreground"
                        :stroke-width="1.75"
                    />
                    <span class="truncate text-[11px] font-semibold">{{
                        feature.label
                    }}</span>
                </div>
            </div>
        </div>
    </section>
</template>
