<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    accent?: string;
    eyebrow?: string;
    icon?: Component;
    actionLabel?: string;
    actionIcon?: Component;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    (e: 'action'): void;
}>();
</script>

<template>
    <div
        class="animate-fade-up stagger-1 relative mb-1.5 overflow-hidden rounded-3xl border border-border/50 bg-card p-4 sm:mb-2 sm:p-5"
    >
        <div
            class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div class="flex-1">
                <div
                    v-if="eyebrow || icon"
                    class="mb-1 flex items-center gap-2"
                >
                    <div
                        v-if="icon"
                        class="rounded-lg bg-primary/10 p-1 text-primary"
                    >
                        <component :is="icon" class="h-3.5 w-3.5" />
                    </div>
                    <span
                        v-if="eyebrow"
                        class="font-sans text-[10px] font-bold text-muted-foreground/80"
                        >{{ eyebrow }}</span
                    >
                </div>
                <h1
                    class="font-display text-xl font-semibold text-foreground sm:text-2xl"
                >
                    {{ title
                    }}<span v-if="accent" class="text-primary">{{
                        ' ' + accent
                    }}</span>
                </h1>
                <p
                    v-if="$slots.default"
                    class="mt-1 max-w-xl text-[11px] leading-relaxed font-medium text-muted-foreground sm:text-xs"
                >
                    <slot />
                </p>
            </div>

            <div
                v-if="$slots.actions || actionLabel"
                class="flex shrink-0 items-center gap-2"
            >
                <slot name="actions">
                    <button
                        type="button"
                        :disabled="disabled"
                        class="group flex min-h-9 items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50"
                        @click="emit('action')"
                    >
                        <component
                            :is="actionIcon"
                            v-if="actionIcon"
                            class="h-3.5 w-3.5"
                        />
                        {{ actionLabel }}
                    </button>
                </slot>
            </div>
        </div>
    </div>
</template>
