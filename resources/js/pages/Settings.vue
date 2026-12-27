<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Bot,
    ChevronRight,
    Coins,
    CreditCard,
    KeyRound,
    LockKeyhole,
    LogOut,
    Palette,
    Settings2,
    ShieldCheck,
    User,
} from 'lucide-vue-next';
import { onMounted } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useOnboarding } from '@/composables/useOnboarding';
import { usePageLoading } from '@/composables/usePageLoading';
import AppLayout from '@/layouts/AppLayout.vue';
import { settings } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Settings',
        href: settings(),
    },
];

const { isLoading } = usePageLoading(400);

const logoutForm = useForm({});

// Onboarding
const tour = useOnboarding(
    [
        {
            title: 'Account Settings',
            description:
                'Manage your account preferences, security, and profile settings in one place.',
            targetSelector: '.tour-settings-hero',
        },
        {
            title: 'Account Section',
            description:
                'Access your profile, security settings like two-factor authentication, and logout when needed.',
        },
    ],
    'seen-tour-settings',
    400,
);

onMounted(() => {
    tour.startIfUnseen();
});

const handleLogout = () => {
    logoutForm.post('/logout');
};
</script>

<template>
    <Head title="Settings" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <template v-if="isLoading">
            <div
                class="flex h-full flex-1 animate-pulse flex-col gap-8 p-6 pb-20 sm:p-8 md:pb-8"
            >
                <div class="flex items-center gap-3">
                    <Skeleton class="h-9 w-9 rounded-xl" />
                    <div>
                        <Skeleton class="mb-1 h-8 w-40" />
                        <Skeleton class="h-4 w-56" />
                    </div>
                </div>
                <div class="max-w-lg space-y-4">
                    <div
                        class="rounded-[20px] border border-border/40 bg-card p-5 lg:p-6"
                    >
                        <div class="mb-4 flex items-center gap-2">
                            <Skeleton class="h-4 w-4 rounded" />
                            <Skeleton class="h-4 w-20" />
                        </div>
                        <Skeleton class="h-12 w-full rounded-lg" />
                    </div>
                </div>
            </div>
        </template>
        <template v-else>
            <div
                class="flex h-full flex-1 flex-col gap-8 overflow-x-auto p-6 pb-20 sm:p-8 md:pb-8"
            >
                <!-- Header -->
                <div
                    :class="[
                        'animate-fade-up stagger-1 tour-settings-hero',
                        tour.highlightClass(1),
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <div class="rounded-xl bg-primary/8 p-2">
                            <Settings2 class="h-5 w-5 text-primary" />
                        </div>
                        <div>
                            <h1
                                class="text-3xl leading-tight font-bold lg:text-4xl"
                            >
                                Settings
                            </h1>
                            <p
                                class="mt-1 font-sans text-sm text-muted-foreground"
                            >
                                Manage your account and preferences
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Settings Cards -->
                <div class="animate-fade-up stagger-2 max-w-lg space-y-4">
                    <!-- Account Section -->
                    <div class="surface-card p-5 lg:p-6">
                        <div class="mb-4 flex items-center gap-2">
                            <User class="h-4 w-4 text-muted-foreground" />
                            <h2
                                class="font-display text-sm font-bold text-foreground"
                            >
                                Account
                            </h2>
                        </div>
                        <div class="space-y-2">
                            <Link
                                href="/settings/profile"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><User
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Profile</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/password"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><LockKeyhole
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Password</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/two-factor"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><ShieldCheck
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Two-Factor Authentication</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/transaction-pin"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><KeyRound
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Transaction PIN</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/currency"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><Coins
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Currency &amp; Payday Buffer</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/ai"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><Bot
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >AI Provider</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/billing"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><CreditCard
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Billing &amp; Plan</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                            <Link
                                href="/settings/appearance"
                                class="group flex items-center justify-between rounded-xl border border-border/40 px-4 py-3 transition-colors hover:bg-muted/30"
                            >
                                <span class="flex items-center gap-3"
                                    ><Palette
                                        class="h-4 w-4 text-muted-foreground"
                                    /><span class="text-sm font-semibold"
                                        >Appearance</span
                                    ></span
                                >
                                <ChevronRight
                                    class="h-4 w-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                        </div>
                        <div class="mt-4 space-y-4">
                            <!-- Logout Button -->
                            <button
                                @click="handleLogout"
                                class="group flex w-full items-center justify-center gap-2 rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm font-semibold text-destructive transition-colors duration-200 hover:border-destructive/60 hover:bg-destructive/15 hover:shadow-md"
                            >
                                <LogOut
                                    class="h-4 w-4 transition-transform duration-200 group-hover:-translate-x-0.5"
                                />
                                Logout
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </AppLayout>

    <OnboardingTour
        :show="tour.showOnboarding.value"
        :step="tour.onboardingStep.value"
        :total="tour.totalSteps"
        :current-step="tour.currentStep.value"
        :tooltip-style="tour.tooltipStyle.value"
        :tooltip-side="tour.tooltipSide.value"
        @next="tour.nextStep()"
        @prev="tour.prevStep()"
        @close="tour.completeOnboarding()"
    />
</template>
