<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

withDefaults(defineProps<{ count?: number }>(), { count: 6 });
</script>

<template>
    <div class="flex animate-pulse flex-col gap-5 md:gap-6">
        <!-- Hero header -->
        <div class="rounded-[24px] border border-border/50 bg-card p-4 sm:p-5">
            <div
                class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
            >
                <div class="flex-1">
                    <div class="mb-1 flex items-center gap-2">
                        <Skeleton class="h-6 w-6 rounded-lg" />
                        <Skeleton class="h-3 w-20" />
                    </div>
                    <Skeleton class="mb-2 h-7 w-40" />
                    <Skeleton class="h-4 w-56" />
                </div>
                <Skeleton class="h-10 w-32 rounded-xl" />
            </div>
        </div>

        <!-- Wallet cards grid -->
        <div
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3"
        >
            <div
                v-for="i in count"
                :key="i"
                class="rounded-[18px] bg-muted/40 p-3 sm:rounded-[24px] sm:p-5"
            >
                <div class="mb-3 flex items-start justify-between sm:mb-4">
                    <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                        <Skeleton
                            class="h-8 w-8 rounded-lg sm:h-10 sm:w-10 sm:rounded-xl"
                        />
                        <div>
                            <Skeleton class="mb-1 h-4 w-20 sm:w-28" />
                            <Skeleton class="h-3 w-12 sm:w-16" />
                        </div>
                    </div>
                </div>
                <Skeleton class="mb-3 h-6 w-28 sm:w-36" />
                <Skeleton class="mb-3 h-8 w-32 sm:w-44" />
                <Skeleton class="mb-2 h-3 w-24" />
                <div class="mt-2 flex gap-2 border-t border-border/20 pt-2">
                    <Skeleton class="h-4 w-16 rounded-full" />
                    <Skeleton class="h-4 w-16 rounded-full" />
                </div>
            </div>
        </div>
    </div>
</template>
