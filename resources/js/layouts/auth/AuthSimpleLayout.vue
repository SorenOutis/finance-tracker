<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from 'lucide-vue-next';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="relative flex min-h-svh items-center justify-center overflow-hidden bg-background p-5 text-foreground sm:p-8"
    >
        <!-- Ambient background -->
        <div aria-hidden="true" class="pointer-events-none absolute inset-0">
            <div
                class="absolute -top-40 left-1/2 h-[420px] w-[720px] -translate-x-1/2 rounded-full bg-primary/10 blur-3xl"
            />
            <div
                class="absolute right-0 bottom-0 h-72 w-72 translate-x-1/3 translate-y-1/3 rounded-full bg-primary/5 blur-3xl"
            />
        </div>

        <div class="relative w-full max-w-md">
            <div class="mb-6 flex justify-center">
                <Link :href="home()" class="flex items-center gap-2.5">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary shadow-sm"
                    >
                        <ArrowUpRight
                            class="size-5 text-primary-foreground"
                        />
                    </div>
                    <span class="font-display text-lg font-semibold">
                        Finance Tracker
                    </span>
                </Link>
            </div>

            <div
                class="rounded-3xl border border-border/60 bg-card p-6 shadow-xl sm:p-8"
            >
                <div class="mb-6 space-y-1.5 text-center">
                    <h1
                        class="font-display text-2xl font-semibold tracking-tight"
                    >
                        {{ title }}
                    </h1>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
