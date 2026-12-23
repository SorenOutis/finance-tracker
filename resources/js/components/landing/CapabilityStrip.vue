<script setup lang="ts">
import {
    ArrowUpRight,
    Bot,
    LineChart,
    PieChart,
    SlidersHorizontal,
} from 'lucide-vue-next';

const capabilities = [
    {
        title: 'Financial Copilot',
        description:
            'Ask questions in plain language and get answers grounded in your recorded numbers.',
        href: '#copilot',
        icon: Bot,
    },
    {
        title: 'Predictive Cash Flow',
        description:
            'See where your balance is heading with scheduled bills, paydays and confidence labels.',
        href: '#forecast',
        icon: LineChart,
    },
    {
        title: 'Spending Intelligence',
        description:
            'Spot unusual spending, recurring charges and categories that deserve attention.',
        href: '#spending',
        icon: PieChart,
    },
    {
        title: 'Scenario Simulator',
        description:
            'Test "what if" decisions against your real baseline without touching a single record.',
        href: '#simulator',
        icon: SlidersHorizontal,
    },
];
</script>

<template>
    <section id="intelligence" class="scroll-mt-20 py-16 sm:py-20">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <p
                class="text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                data-reveal
            >
                Four pillars of financial intelligence
            </p>

            <div
                class="mt-6 grid gap-px overflow-hidden rounded-2xl border border-border/60 bg-border/50 sm:grid-cols-2 lg:grid-cols-4"
            >
                <a
                    v-for="(capability, index) in capabilities"
                    :key="capability.title"
                    :href="capability.href"
                    class="group relative bg-card p-5 transition-colors hover:bg-accent/40 sm:p-6"
                    data-reveal
                    :data-reveal-delay="index * 0.06"
                >
                    <component
                        :is="capability.icon"
                        class="size-5 text-landing-accent"
                        :stroke-width="1.75"
                    />
                    <h3
                        class="mt-4 text-[15px] font-semibold tracking-[-0.01em]"
                    >
                        {{ capability.title }}
                    </h3>
                    <p
                        class="mt-1.5 text-[13px] leading-relaxed text-muted-foreground"
                    >
                        {{ capability.description }}
                    </p>
                    <ArrowUpRight
                        class="mt-4 size-4 text-muted-foreground transition-transform duration-300 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                    />
                </a>
            </div>
        </div>
    </section>
</template>
