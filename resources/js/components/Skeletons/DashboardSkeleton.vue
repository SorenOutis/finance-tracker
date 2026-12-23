<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import StatCardSkeleton from './StatCardSkeleton.vue';
</script>

<template>
    <div class="flex h-full animate-pulse flex-col gap-4 p-3 sm:p-8 md:gap-6">
        <!-- Hero section -->
        <div class="rounded-3xl border border-border/50 bg-card p-4 sm:p-5">
            <div
                class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
            >
                <div class="flex-1">
                    <div class="mb-2 flex items-center gap-2">
                        <Skeleton class="h-6 w-6 rounded-lg" />
                        <Skeleton class="h-3 w-20" />
                    </div>
                    <Skeleton class="mb-2 h-7 w-48" />
                    <Skeleton class="h-4 w-72" />
                </div>
                <Skeleton class="h-14 w-56 rounded-xl" />
            </div>
        </div>

        <!-- Stat cards (2x2 grid) -->
        <div class="grid grid-cols-2 gap-2.5 md:grid-cols-4 lg:gap-4">
            <div v-for="i in 4" :key="i">
                <StatCardSkeleton />
            </div>
        </div>

        <!-- Wallet strip -->
        <div>
            <div class="mb-2 flex items-center justify-between px-1">
                <Skeleton class="h-3 w-24" />
                <Skeleton class="h-3 w-16" />
            </div>
            <div class="flex gap-2.5 overflow-hidden">
                <div
                    v-for="i in 3"
                    :key="'wallet-' + i"
                    class="w-48 shrink-0 rounded-2xl bg-muted/60 p-3.5 sm:w-65 sm:rounded-2xl sm:p-5"
                >
                    <Skeleton class="mb-3 h-3 w-16" />
                    <Skeleton class="mb-4 h-5 w-28" />
                    <Skeleton class="mb-3 h-7 w-32" />
                    <Skeleton class="mb-2 h-3 w-20" />
                    <div class="mt-2 flex gap-2 border-t border-border/20 pt-2">
                        <Skeleton class="h-4 w-16 rounded-full" />
                        <Skeleton class="h-4 w-16 rounded-full" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Incomes strip -->
        <div>
            <div class="mb-2 flex items-center justify-between px-1">
                <Skeleton class="h-3 w-24" />
                <Skeleton class="h-3 w-16" />
            </div>
            <div class="flex gap-2.5 overflow-hidden">
                <div
                    v-for="i in 2"
                    :key="'inc-' + i"
                    class="w-44 shrink-0 rounded-2xl bg-muted/60 p-3.5 sm:w-60 sm:rounded-2xl"
                >
                    <Skeleton class="mb-3 h-4 w-24" />
                    <Skeleton class="mb-2 h-7 w-28" />
                    <div
                        class="flex justify-between border-t border-border/20 pt-2"
                    >
                        <Skeleton class="h-3 w-16" />
                        <Skeleton class="h-3 w-20" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Bills strip -->
        <div>
            <div class="mb-2 flex items-center justify-between px-1">
                <Skeleton class="h-3 w-24" />
                <Skeleton class="h-3 w-16" />
            </div>
            <div class="flex gap-2.5 overflow-hidden">
                <div
                    v-for="i in 2"
                    :key="'bill-' + i"
                    class="w-44 shrink-0 rounded-2xl bg-muted/60 p-3.5 sm:w-60 sm:rounded-2xl"
                >
                    <Skeleton class="mb-3 h-4 w-24" />
                    <Skeleton class="mb-2 h-7 w-28" />
                    <div
                        class="flex justify-between border-t border-border/20 pt-2"
                    >
                        <Skeleton class="h-3 w-16" />
                        <Skeleton class="h-3 w-20" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Transaction chips + Income vs Expense -->
        <div class="grid gap-2.5 md:grid-cols-2">
            <div
                class="flex flex-wrap gap-1.5 rounded-2xl border border-border/40 bg-card p-3.5"
            >
                <Skeleton
                    v-for="i in 4"
                    :key="'chip-' + i"
                    class="h-6 w-24 rounded-full"
                />
            </div>
            <div class="rounded-2xl border border-border/40 bg-card p-3.5">
                <Skeleton class="mb-2 h-3 w-32" />
                <Skeleton class="mb-1 h-2 w-full rounded-full" />
                <div class="flex justify-between">
                    <Skeleton class="h-3 w-20" />
                    <Skeleton class="h-3 w-20" />
                </div>
            </div>
        </div>

        <!-- Rings row (3 col) -->
        <div class="grid grid-cols-2 gap-2.5 lg:grid-cols-3">
            <div
                v-for="i in 3"
                :key="'ring-' + i"
                class="flex flex-col items-center rounded-2xl border border-border/40 bg-card p-3.5 sm:p-4"
            >
                <Skeleton class="mb-3 h-3 w-24" />
                <Skeleton class="h-20 w-20 rounded-full sm:h-24 sm:w-24" />
                <Skeleton class="mt-2 h-3 w-16" />
            </div>
        </div>

        <!-- Sparkline + Top Expense + Streak -->
        <div class="grid gap-2.5 md:grid-cols-3">
            <div
                class="rounded-2xl border border-border/40 bg-card p-3.5 sm:p-4 md:col-span-2"
            >
                <Skeleton class="mb-1 h-5 w-32" />
                <Skeleton class="mb-3 h-3 w-24" />
                <Skeleton class="h-30 w-full rounded-lg sm:h-35" />
            </div>
            <div class="grid grid-cols-2 gap-2.5 md:block md:space-y-3">
                <div
                    class="rounded-2xl border border-border/40 bg-card p-3.5 sm:p-4"
                >
                    <Skeleton class="mb-2 h-3 w-24" />
                    <Skeleton class="mb-1 h-6 w-28" />
                    <Skeleton class="mb-1 h-4 w-20" />
                    <Skeleton class="h-3 w-32" />
                </div>
                <div
                    class="rounded-2xl border border-border/40 bg-card p-3.5 sm:p-4"
                >
                    <Skeleton class="mb-2 h-3 w-24" />
                    <Skeleton class="mb-1 h-8 w-12" />
                    <Skeleton class="h-3 w-36" />
                </div>
            </div>
        </div>
    </div>
</template>
