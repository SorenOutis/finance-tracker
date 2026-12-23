<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

withDefaults(defineProps<{ count?: number }>(), { count: 6 });
</script>

<template>
    <div
        class="animate-fade-up stagger-3 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3"
    >
        <div
            v-for="i in count"
            :key="i"
            class="relative animate-pulse overflow-hidden rounded-2xl bg-muted/40 p-3 sm:rounded-3xl sm:p-5"
        >
            <!-- Card header -->
            <div class="mb-3 flex items-start justify-between sm:mb-4">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                    <Skeleton
                        class="h-8 w-8 rounded-lg sm:h-10 sm:w-10 sm:rounded-xl"
                    />
                    <div class="min-w-0">
                        <Skeleton class="mb-1 h-4 w-20 sm:w-28" />
                        <Skeleton class="h-3 w-14 sm:w-20" />
                    </div>
                </div>
            </div>

            <!-- Content -->
            <div class="space-y-3 sm:space-y-4">
                <Skeleton class="h-7 w-24 sm:w-32" />
                <div
                    class="flex flex-col gap-2 border-t border-border/20 pt-3 sm:flex-row sm:items-center sm:justify-between sm:pt-4"
                >
                    <div>
                        <Skeleton class="mb-1 h-3 w-16" />
                        <Skeleton class="h-4 w-24" />
                    </div>
                    <Skeleton class="h-5 w-16 rounded-full" />
                </div>
            </div>
        </div>
    </div>
</template>
