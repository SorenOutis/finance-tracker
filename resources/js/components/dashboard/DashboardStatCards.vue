<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight } from 'lucide-vue-next';
import type { Component } from 'vue';

interface StatCard {
    label: string;
    value: string;
    icon: Component;
    tint: string;
    change: number | null;
    changeInverted: boolean;
    colorClass?: string;
}

defineProps<{
    stats: StatCard[];
    highlightClass?: string;
    elevated?: boolean;
}>();
</script>

<template>
    <div
        :class="[
            'grid grid-cols-2 gap-3 md:grid-cols-4 lg:gap-4',
            highlightClass || '',
            elevated ? 'relative z-[100]' : '',
        ]"
    >
        <div
            v-for="(stat, idx) in stats"
            :key="stat.label"
            :class="[
                'group premium-hover animate-fade-up relative cursor-default overflow-hidden rounded-2xl border border-border/40 bg-card/20 p-3.5 sm:rounded-[20px] sm:p-4',
                `stagger-${idx + 1}`,
                stat.tint,
            ]"
        >
            <div
                class="pointer-events-none absolute top-0 right-0 h-16 w-16 opacity-[0.03] sm:h-20 sm:w-20"
            >
                <component
                    :is="stat.icon"
                    class="size-16 translate-x-4 -translate-y-4 sm:size-20"
                />
            </div>
            <div class="mb-1 flex items-center justify-between">
                <p
                    class="font-sans text-[8px] font-bold text-muted-foreground/80 sm:text-[9px]"
                >
                    {{ stat.label }}
                </p>
                <span
                    v-if="stat.change != null"
                    :class="[
                        'px-1.2 py-0.3 inline-flex items-center gap-0.5 rounded-full text-[7px] font-bold sm:text-[8px]',
                        stat.changeInverted
                            ? stat.change <= 0
                                ? 'bg-fin-gain/12 text-fin-gain'
                                : 'bg-fin-loss/12 text-fin-loss'
                            : stat.change >= 0
                              ? 'bg-fin-gain/12 text-fin-gain'
                              : 'bg-fin-loss/12 text-fin-loss',
                    ]"
                >
                    <component
                        :is="
                            stat.changeInverted
                                ? stat.change <= 0
                                    ? ArrowDownRight
                                    : ArrowUpRight
                                : stat.change >= 0
                                  ? ArrowUpRight
                                  : ArrowDownRight
                        "
                        class="h-2 w-2"
                    />
                    {{ Math.abs(stat.change).toFixed(1) }}%
                </span>
            </div>
            <div class="pt-0.5">
                <p
                    :class="[
                        'font-display text-lg leading-none font-semibold sm:text-2xl',
                        stat.colorClass || 'text-foreground',
                    ]"
                >
                    {{ stat.value }}
                </p>
            </div>
        </div>
    </div>
</template>
