<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    CreditCard,
    ExternalLink,
    ShieldCheck,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import SubscriptionBadge from '@/components/SubscriptionBadge.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface BillingPlan {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    price: number;
    priceLabel: string;
    billingInterval: string;
    intervalLabel: string;
    features: string[];
    trialDays: number;
    trialText: string;
    trialAvailable: boolean;
    trialUsed: boolean;
    isCurrent: boolean;
}

interface CurrentSubscription {
    id: number;
    planName: string;
    planSlug: string | null;
    status: string;
    statusLabel: string;
    startsAt: string | null;
    renewsAt: string | null;
    renewsAtLabel: string;
    canceledAt: string | null;
    canceledAtLabel: string | null;
    provider: string;
    isActive: boolean;
    isTrial: boolean;
    isPolar: boolean;
    canManagePortal: boolean;
    canCancelLocal: boolean;
}

interface BillingCelebration {
    kind: 'subscription' | 'trial' | 'pending';
    planName: string;
    renewsAtLabel: string | null;
    trialDays: number;
    features: string[];
}

const props = defineProps<{
    polarEnabled: boolean;
    demoMode: boolean;
    currency: { code: string; symbol: string };
    status: string | null;
    error: string | null;
    celebration: BillingCelebration | null;
    currentSubscription: CurrentSubscription | null;
    plans: BillingPlan[];
}>();

const showCelebration = ref(Boolean(props.celebration));
const activeCelebration = ref<BillingCelebration | null>(
    props.celebration ?? null,
);

watch(
    () => props.celebration,
    (value) => {
        if (value) {
            activeCelebration.value = value;
            showCelebration.value = true;
        }
    },
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings' },
    { title: 'Billing', href: '/settings/billing' },
];

const processing = ref<string | null>(null);

const hasActiveSubscription = computed(
    () => props.currentSubscription?.isActive === true,
);

const resolveTier = (
    name?: string | null,
    slug?: string | null,
): 'pro' | 'enterprise' => {
    const haystack = `${name ?? ''} ${slug ?? ''}`.toLowerCase();
    return haystack.includes('enterprise') ? 'enterprise' : 'pro';
};

const currentPlanTier = computed(() =>
    resolveTier(
        props.currentSubscription?.planName,
        props.currentSubscription?.planSlug,
    ),
);

const celebrationTier = computed(() =>
    resolveTier(activeCelebration.value?.planName),
);

const celebrationBadgeLabel = computed(() => {
    if (!activeCelebration.value) {
        return '';
    }

    const base = celebrationTier.value === 'enterprise' ? 'Enterprise' : 'Pro';

    if (activeCelebration.value.kind === 'trial') {
        return `${base} · Trial`;
    }

    if (activeCelebration.value.kind === 'pending') {
        return 'Payment Confirmed';
    }

    return `${base} Member`;
});

const startCheckout = (plan: BillingPlan): void => {
    if (processing.value !== null) {
        return;
    }

    processing.value = plan.slug;
    router.post(
        '/settings/billing/checkout',
        { plan: plan.slug },
        {
            onFinish: () => {
                processing.value = null;
            },
        },
    );
};

const startTrial = (plan: BillingPlan): void => {
    if (processing.value !== null) {
        return;
    }

    processing.value = `trial:${plan.slug}`;
    router.post(
        '/settings/billing/trial',
        { plan: plan.slug },
        {
            onFinish: () => {
                processing.value = null;
            },
        },
    );
};

const openPortal = (): void => {
    if (processing.value !== null) {
        return;
    }

    processing.value = 'portal';
    router.post(
        '/settings/billing/portal',
        {},
        {
            onFinish: () => {
                processing.value = null;
            },
        },
    );
};

const cancelLocal = (): void => {
    if (processing.value !== null) {
        return;
    }

    if (!window.confirm('Cancel this subscription?')) {
        return;
    }

    processing.value = 'cancel';
    router.delete('/settings/billing/subscription', {
        onFinish: () => {
            processing.value = null;
        },
    });
};

const statusClasses = (status: string): string => {
    if (status === 'active') {
        return 'bg-fin-gain/12 text-fin-gain';
    }

    if (status === 'trialing') {
        return 'bg-primary/12 text-primary';
    }

    if (status === 'past_due') {
        return 'bg-destructive/12 text-destructive';
    }

    return 'bg-muted/60 text-muted-foreground';
};
</script>

<template>
    <Head title="Billing" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <div class="flex items-center gap-3">
                <Link
                    href="/settings"
                    class="rounded-xl border border-border/60 bg-card p-2 text-muted-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    aria-label="Back to settings"
                >
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-primary/8 p-2">
                        <CreditCard class="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <h1
                            class="font-display text-2xl font-semibold text-foreground sm:text-3xl"
                        >
                            Billing
                        </h1>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Manage your plan and payment method
                        </p>
                    </div>
                </div>
            </div>

            <div
                v-if="status"
                class="max-w-2xl rounded-2xl border border-fin-gain/30 bg-fin-gain/8 px-4 py-3 text-xs font-semibold text-fin-gain"
            >
                {{ status }}
            </div>

            <div
                v-if="error"
                class="max-w-2xl rounded-2xl border border-destructive/30 bg-destructive/8 px-4 py-3 text-xs font-semibold text-destructive"
            >
                {{ error }}
            </div>

            <!-- Current subscription -->
            <div
                class="surface-card max-w-2xl space-y-4 p-4 sm:rounded-[20px] sm:p-6"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p
                            class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            Current plan
                        </p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <h2
                                class="font-display text-xl font-semibold text-foreground"
                            >
                                {{
                                    hasActiveSubscription
                                        ? currentSubscription?.planName
                                        : 'Free'
                                }}
                            </h2>
                            <SubscriptionBadge
                                v-if="
                                    hasActiveSubscription && currentSubscription
                                "
                                :tier="currentPlanTier"
                                :is-trial="currentSubscription.isTrial"
                                size="md"
                            />
                        </div>
                    </div>
                    <span
                        v-if="currentSubscription"
                        class="rounded-full px-2.5 py-1 text-[10px] font-bold"
                        :class="statusClasses(currentSubscription.status)"
                    >
                        {{ currentSubscription.statusLabel }}
                    </span>
                </div>

                <template v-if="hasActiveSubscription && currentSubscription">
                    <p class="text-xs text-muted-foreground">
                        <template v-if="currentSubscription.canceledAtLabel">
                            Ends on {{ currentSubscription.canceledAtLabel }}.
                        </template>
                        <template v-else-if="currentSubscription.isTrial">
                            Free trial ends on
                            {{ currentSubscription.renewsAtLabel }}. No card
                            required.
                        </template>
                        <template v-else-if="currentSubscription.renewsAt">
                            Renews on {{ currentSubscription.renewsAtLabel }}.
                        </template>
                        <template v-else>
                            One-time payment. No renewal.
                        </template>
                        <span class="ml-1">
                            Billed via {{ currentSubscription.provider }}.
                        </span>
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <button
                            v-if="currentSubscription.canManagePortal"
                            type="button"
                            :disabled="processing !== null"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-50"
                            @click="openPortal"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            Manage billing
                        </button>
                        <button
                            v-if="currentSubscription.canCancelLocal"
                            type="button"
                            :disabled="processing !== null"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-destructive/40 bg-destructive/5 px-4 py-2 text-xs font-bold text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-50"
                            @click="cancelLocal"
                        >
                            Cancel subscription
                        </button>
                    </div>
                </template>
                <p v-else class="text-xs leading-relaxed text-muted-foreground">
                    You are on the Free plan. Every feature is included in Free.
                    Paid plans add priority email support.
                    <span v-if="currentSubscription">
                        Last plan: {{ currentSubscription.planName }} ({{
                            currentSubscription.statusLabel
                        }}).
                    </span>
                </p>
            </div>

            <!-- Available plans -->
            <div class="grid max-w-4xl gap-4 sm:grid-cols-2">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    class="surface-card flex flex-col gap-4 p-4 sm:rounded-[20px] sm:p-5"
                    :class="
                        plan.isCurrent
                            ? 'border-primary/50 ring-1 ring-primary/20'
                            : ''
                    "
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3
                                class="font-display text-base font-semibold text-foreground"
                            >
                                {{ plan.name }}
                            </h3>
                            <span
                                v-if="plan.isCurrent"
                                class="rounded-full bg-primary/12 px-2 py-0.5 text-[10px] font-bold text-primary"
                            >
                                Current
                            </span>
                        </div>
                        <p
                            v-if="plan.description"
                            class="mt-1 text-[11px] leading-relaxed text-muted-foreground"
                        >
                            {{ plan.description }}
                        </p>
                    </div>

                    <div class="flex items-end gap-1">
                        <span
                            class="font-display text-3xl font-semibold tracking-tight text-foreground"
                        >
                            {{ plan.priceLabel }}
                        </span>
                        <span class="pb-1 text-[11px] text-muted-foreground">
                            {{ plan.intervalLabel }}
                        </span>
                    </div>

                    <p
                        v-if="plan.trialText"
                        class="rounded-xl bg-primary/8 px-3 py-2 text-[11px] font-semibold text-primary"
                    >
                        {{ plan.trialText }}
                        <span v-if="plan.trialAvailable">
                            · No card required
                        </span>
                        <span
                            v-else-if="
                                plan.trialUsed &&
                                plan.trialDays > 0 &&
                                !plan.isCurrent
                            "
                        >
                            · Trial already used
                        </span>
                    </p>

                    <ul v-if="plan.features.length" class="space-y-1.5">
                        <li
                            v-for="feature in plan.features"
                            :key="feature"
                            class="flex items-start gap-2 text-[11px] text-foreground/80"
                        >
                            <Check
                                class="mt-0.5 h-3.5 w-3.5 shrink-0 text-fin-gain"
                                :stroke-width="2.5"
                            />
                            <span>{{ feature }}</span>
                        </li>
                    </ul>

                    <div class="mt-auto space-y-2">
                        <button
                            v-if="plan.trialAvailable"
                            type="button"
                            :disabled="processing !== null"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="startTrial(plan)"
                        >
                            {{
                                processing === `trial:${plan.slug}`
                                    ? 'Starting trial...'
                                    : plan.trialText ||
                                      `Start ${plan.trialDays}-day free trial`
                            }}
                        </button>
                        <button
                            type="button"
                            :disabled="processing !== null || plan.isCurrent"
                            :class="
                                plan.trialAvailable
                                    ? 'inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-border/60 bg-card px-4 py-2 text-xs font-bold text-foreground transition-colors hover:border-primary/40 hover:text-primary disabled:cursor-not-allowed disabled:opacity-50'
                                    : 'inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50'
                            "
                            @click="startCheckout(plan)"
                        >
                            {{
                                plan.isCurrent
                                    ? 'Current plan'
                                    : processing === plan.slug
                                      ? 'Opening checkout...'
                                      : plan.trialAvailable
                                        ? `Subscribe and pay for ${plan.name}`
                                        : `Choose ${plan.name}`
                            }}
                        </button>
                    </div>
                </article>

                <div
                    v-if="!plans.length"
                    class="surface-card p-5 text-xs text-muted-foreground sm:col-span-2"
                >
                    No paid plans are available yet.
                </div>
            </div>

            <div
                class="flex max-w-2xl items-start gap-2 rounded-2xl border border-border/50 bg-card p-3 text-[10px] leading-relaxed text-muted-foreground"
            >
                <ShieldCheck class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary" />
                <span v-if="demoMode">
                    Polar keys are not set. Checkout in this environment
                    activates a demo subscription so you can test the flow.
                </span>
                <span v-else-if="!polarEnabled">
                    Payments are not configured. Contact support to enable
                    billing.
                </span>
                <span v-else>
                    Payments are processed securely by Polar. Card and billing
                    details never touch this server.
                </span>
            </div>
        </div>

        <!-- Subscription / Trial Congratulation Modal (Apple HIG + Linear style) -->
        <Dialog v-model:open="showCelebration">
            <DialogContent
                class="max-w-[420px] gap-0 overflow-hidden rounded-[24px] border border-border/60 bg-card p-0 shadow-2xl"
            >
                <template v-if="activeCelebration">
                    <DialogHeader
                        class="relative bg-[radial-gradient(ellipse_at_top,rgba(255,255,255,0.08),transparent_70%)] px-6 pt-7 pb-5 text-center sm:text-center"
                    >
                        <div
                            class="mx-auto mb-3.5 flex h-12 w-12 items-center justify-center rounded-full bg-foreground text-background ring-4 ring-foreground/10"
                        >
                            <Check class="h-5 w-5 stroke-[2.25]" />
                        </div>
                        <div class="flex justify-center">
                            <SubscriptionBadge
                                :tier="celebrationTier"
                                :is-trial="activeCelebration.kind === 'trial'"
                                size="hero"
                                :label="celebrationBadgeLabel"
                            />
                        </div>
                        <DialogTitle
                            class="font-display mt-3 text-2xl font-semibold tracking-tight text-foreground"
                        >
                            Welcome to {{ activeCelebration.planName }}
                        </DialogTitle>
                        <DialogDescription
                            class="mt-1.5 text-sm leading-relaxed text-muted-foreground"
                        >
                            <template v-if="activeCelebration.kind === 'trial'">
                                Your {{ activeCelebration.trialDays }}-day free
                                trial is active<template
                                    v-if="activeCelebration.renewsAtLabel"
                                >
                                    until
                                    {{
                                        activeCelebration.renewsAtLabel
                                    }} </template
                                >. No card required.
                            </template>
                            <template
                                v-else-if="activeCelebration.kind === 'pending'"
                            >
                                Payment received. Your
                                {{ activeCelebration.planName }} features will
                                finish activating shortly.
                            </template>
                            <template v-else>
                                Your {{ activeCelebration.planName }} plan is
                                active<template
                                    v-if="activeCelebration.renewsAtLabel"
                                >
                                    and renews on
                                    {{
                                        activeCelebration.renewsAtLabel
                                    }} </template
                                >.
                            </template>
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="mx-6 rounded-2xl border border-border/50 bg-muted/30 p-4"
                    >
                        <div class="space-y-2.5 text-xs">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="text-muted-foreground">Plan</span>
                                <span class="font-medium text-foreground">{{
                                    activeCelebration.planName
                                }}</span>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="text-muted-foreground"
                                    >Status</span
                                >
                                <span
                                    class="inline-flex items-center rounded-full bg-foreground/10 px-2.5 py-0.5 text-[11px] font-medium text-foreground"
                                >
                                    {{
                                        activeCelebration.kind === 'trial'
                                            ? 'Trial'
                                            : activeCelebration.kind ===
                                                'pending'
                                              ? 'Activating'
                                              : 'Active'
                                    }}
                                </span>
                            </div>
                            <div
                                v-if="activeCelebration.renewsAtLabel"
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="text-muted-foreground">
                                    {{
                                        activeCelebration.kind === 'trial'
                                            ? 'Trial ends'
                                            : 'Next billing'
                                    }}
                                </span>
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                >
                                    {{ activeCelebration.renewsAtLabel }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="activeCelebration.features.length"
                            class="mt-3 border-t border-border/40 pt-3"
                        >
                            <p
                                class="mb-2 text-[11px] font-medium text-muted-foreground"
                            >
                                Included in your plan
                            </p>
                            <ul class="space-y-1.5">
                                <li
                                    v-for="feature in activeCelebration.features"
                                    :key="feature"
                                    class="flex items-start gap-2 text-xs text-foreground"
                                >
                                    <Check
                                        class="mt-0.5 h-3.5 w-3.5 shrink-0 text-foreground/70"
                                    />
                                    <span>{{ feature }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2 px-6 pt-5 pb-6">
                        <Link
                            href="/dashboard"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 active:scale-[0.99]"
                        >
                            Go to dashboard
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                        <button
                            type="button"
                            class="w-full rounded-xl py-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
                            @click="showCelebration = false"
                        >
                            Stay on billing
                        </button>
                    </div>
                </template>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
