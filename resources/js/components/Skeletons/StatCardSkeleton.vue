<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div
        class="group animate-pulse rounded-2xl border border-border/40 bg-card p-3.5 sm:rounded-[20px] sm:p-4"
    >
        <div class="mb-2 flex items-center justify-between">
            <Skeleton class="h-3 w-24" />
            <Skeleton class="h-3 w-12 rounded-full" />
        </div>
        <Skeleton class="mt-2 h-7 w-28" />
    </div>
</template>
