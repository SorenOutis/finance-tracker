<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div
        class="animate-pulse rounded-3xl border border-border/50 bg-card p-4 sm:p-5"
    >
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div class="flex-1">
                <div class="mb-1 flex items-center gap-2">
                    <Skeleton class="h-6 w-6 rounded-lg" />
                    <Skeleton class="h-3 w-20" />
                </div>
                <Skeleton class="mb-2 h-7 w-40" />
                <Skeleton class="h-4 w-64" />
            </div>
            <Skeleton class="h-10 w-36 rounded-xl" />
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
            <Skeleton v-for="i in 3" :key="i" class="h-8 w-28 rounded-full" />
        </div>
    </div>
</template>
