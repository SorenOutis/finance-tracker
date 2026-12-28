<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { StorageSerializers, useSessionStorage } from '@vueuse/core';
import {
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    Bitcoin,
    CheckCircle2,
    Coins,
    CreditCard,
    Landmark,
    MoreHorizontal,
    Pencil,
    Smartphone,
    Tags,
    Target,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import type { Component } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useHaptic } from '@/composables/useHaptic';
import { complete, store } from '@/routes/onboarding';

interface CurrencyOption {
    value: string;
    label: string;
    symbol: string;
}

const props = defineProps<{
    currencies: CurrencyOption[];
}>();

type AnswerKey =
    | 'wallet_name'
    | 'wallet_type'
    | 'balance'
    | 'monthly_income'
    | 'monthly_budget';

interface ChipOption {
    label: string;
    value: string;
    icon?: Component;
}

interface HistoryEntry {
    key: AnswerKey;
    label: string;
    raw: string;
    icon?: Component;
}

interface Question {
    key: AnswerKey;
    prompt: string;
    hint?: string;
    inputMode: 'text' | 'decimal' | 'chips';
    placeholder?: string;
    chips?: ChipOption[];
    skippable?: boolean;
    skipLabel?: string;
    reaction?: (entry: HistoryEntry) => string;
}

type ChipTone = 'green' | 'amber' | 'violet' | 'blue' | 'rose';

type IntroSegment =
    | { kind: 'text'; text: string }
    | { kind: 'chip'; label: string; tone: ChipTone; icon?: Component };

interface ScriptItem {
    id: string;
    role: 'bot' | 'user';
    text?: string;
    segments?: IntroSegment[];
    icon?: Component;
    kind?: 'intro' | 'question' | 'summary';
    questionKey?: AnswerKey;
    historyIndex?: number;
    delay?: number;
}

interface DraftAnswer {
    key: AnswerKey;
    label: string;
    raw: string;
}

interface OnboardingDraft {
    started: boolean;
    history: DraftAnswer[];
    form: {
        account_name: string;
        account_type: string;
        initial_balance: string;
        currency: string;
        monthly_income: string;
        monthly_budget: string;
    };
}

const page = usePage();
const firstName = computed(
    () => (page.props.auth?.user?.name || 'there').split(' ')[0],
);

const haptic = useHaptic();

const walletTypes: { label: string; value: string; icon: Component }[] = [
    { label: 'Cash', value: 'cash', icon: Coins },
    { label: 'GCash', value: 'gcash', icon: Smartphone },
    { label: 'Maya', value: 'maya', icon: Smartphone },
    { label: 'PayPal', value: 'paypal', icon: Wallet },
    { label: 'Bank', value: 'bank', icon: Landmark },
    { label: 'Credit Card', value: 'credit_card', icon: CreditCard },
    { label: 'Crypto', value: 'crypto', icon: Bitcoin },
    { label: 'Other', value: 'other', icon: MoreHorizontal },
];

const questions: Question[] = [
    {
        key: 'wallet_name',
        prompt: 'What should we call your main wallet?',
        inputMode: 'text',
        placeholder: 'e.g. Savings',
        chips: [
            { label: 'Main Wallet', value: 'Main Wallet' },
            { label: 'Everyday Wallet', value: 'Everyday Wallet' },
        ],
        reaction: (entry) => `${entry.label} it is.`,
    },
    {
        key: 'wallet_type',
        prompt: 'What type of wallet is it?',
        inputMode: 'chips',
        chips: walletTypes.map((type) => ({
            label: type.label,
            value: type.value,
            icon: type.icon,
        })),
        reaction: (entry) => `${entry.label} works well.`,
    },
    {
        key: 'balance',
        prompt: 'How much is in it right now?',
        hint: 'Use your current balance so totals start accurate.',
        inputMode: 'decimal',
        placeholder: '0.00',
        reaction: (entry) => `Starting from ${entry.label}.`,
    },
    {
        key: 'monthly_income',
        prompt: 'What is your monthly income? I can add it as a recurring income.',
        hint: 'An estimate is fine. You can skip this step.',
        inputMode: 'decimal',
        placeholder: 'e.g. 45000',
        skippable: true,
        skipLabel: 'No income yet',
        reaction: (entry) =>
            entry.raw === ''
                ? 'No income for now - easy to add later.'
                : `${entry.label} a month. I will add it as recurring income.`,
    },
    {
        key: 'monthly_budget',
        prompt: 'Last one: do you want a monthly budget?',
        hint: 'I will track your spending against this monthly limit.',
        inputMode: 'decimal',
        placeholder: 'e.g. 20000',
        skippable: true,
        skipLabel: 'No budget yet',
        reaction: (entry) =>
            entry.raw === ''
                ? 'No budget yet - you can set one later.'
                : `Keeping you under ${entry.label} a month.`,
    },
];

const form = useForm({
    account_name: 'Main Wallet',
    account_type: 'cash',
    initial_balance: '0',
    currency: props.currencies[0]?.value ?? 'PHP',
    monthly_income: '',
    monthly_budget: '',
});

const started = ref(false);
const history = ref<HistoryEntry[]>([]);
const visibleCount = ref(0);
const typing = ref(false);
const answer = ref('');
const error = ref('');
const errorTick = ref(0);
const threadRef = ref<HTMLElement | null>(null);
const inputRef = ref<HTMLInputElement | null>(null);
let revealTimers: number[] = [];

const skipping = ref(false);

// Keep answers in sessionStorage so a refresh or accidental navigation does
// not throw away the conversation.
const draft = useSessionStorage<OnboardingDraft | null>(
    `onboarding-draft-${page.props.auth?.user?.id ?? 'guest'}`,
    null,
    { serializer: StorageSerializers.object },
);

const restoredDraft =
    draft.value && (draft.value.started || draft.value.history.length > 0)
        ? draft.value
        : null;

let instantReveal = false;

if (restoredDraft) {
    started.value = restoredDraft.started;
    history.value = restoredDraft.history.map((entry) => ({
        ...entry,
        icon:
            entry.key === 'wallet_type'
                ? walletTypes.find((type) => type.value === entry.raw)?.icon
                : undefined,
    }));
    form.account_name = restoredDraft.form.account_name;
    form.account_type = restoredDraft.form.account_type;
    form.initial_balance = restoredDraft.form.initial_balance;
    form.currency = restoredDraft.form.currency;
    form.monthly_income = restoredDraft.form.monthly_income;
    form.monthly_budget = restoredDraft.form.monthly_budget;
    instantReveal = true;
}

watch(
    () => ({
        started: started.value,
        history: history.value.map(({ key, label, raw }) => ({
            key,
            label,
            raw,
        })),
        form: {
            account_name: form.account_name,
            account_type: form.account_type,
            initial_balance: form.initial_balance,
            currency: form.currency,
            monthly_income: form.monthly_income,
            monthly_budget: form.monthly_budget,
        },
    }),
    (value) => {
        draft.value = value.started || value.history.length > 0 ? value : null;
    },
    { deep: true },
);

const chipToneClasses: Record<ChipTone, string> = {
    green: 'bg-emerald-500/10 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300',
    amber: 'bg-amber-500/10 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300',
    violet: 'bg-violet-500/10 text-violet-700 dark:bg-violet-400/10 dark:text-violet-300',
    blue: 'bg-sky-500/10 text-sky-700 dark:bg-sky-400/10 dark:text-sky-300',
    rose: 'bg-rose-500/10 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300',
};

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const introBubbles = computed<IntroSegment[][]>(() => [
    [{ kind: 'text', text: `Hi, ${firstName.value}.` }],
    [
        {
            kind: 'text',
            text: "I'm Fin. I'll get your workspace ready in a minute: a ",
        },
        { kind: 'chip', label: 'wallet', tone: 'green', icon: Wallet },
        { kind: 'text', text: ', a ' },
        { kind: 'chip', label: 'budget', tone: 'amber', icon: Target },
        { kind: 'text', text: ' and your ' },
        { kind: 'chip', label: 'categories', tone: 'violet', icon: Tags },
        { kind: 'text', text: '.' },
    ],
    [
        {
            kind: 'text',
            text: 'Five quick questions. Tap any answer to change it.',
        },
    ],
]);

const script = computed<ScriptItem[]>(() => {
    const items: ScriptItem[] = introBubbles.value.map((segments, index) => ({
        id: `intro-${index}`,
        role: 'bot',
        segments,
        kind: 'intro',
        delay: index === 0 ? 300 : 450,
    }));

    if (!started.value) {
        return items;
    }

    for (const [index, question] of questions.entries()) {
        const answered = history.value[index];

        if (!answered && history.value.length < index) {
            break;
        }

        items.push({
            id: `q-${question.key}`,
            role: 'bot',
            text: question.prompt,
            kind: 'question',
            questionKey: question.key,
            delay: index === 0 ? 400 : 450,
        });

        if (answered) {
            items.push({
                id: `a-${question.key}-${index}`,
                role: 'user',
                text: answered.label,
                icon: answered.icon,
                historyIndex: index,
            });

            if (question.reaction) {
                items.push({
                    id: `r-${question.key}-${index}`,
                    role: 'bot',
                    text: question.reaction(answered),
                    delay: 300,
                });
            }
        }
    }

    if (history.value.length === questions.length) {
        items.push({
            id: 'summary',
            role: 'bot',
            kind: 'summary',
            delay: 600,
        });
    }

    return items;
});

const visibleItems = computed(() => script.value.slice(0, visibleCount.value));

const latestItemId = computed(
    () => visibleItems.value[visibleItems.value.length - 1]?.id,
);

const showAvatar = (id: string): boolean =>
    !typing.value && latestItemId.value === id;

const currentQuestion = computed<Question | null>(() =>
    history.value.length < questions.length
        ? questions[history.value.length]
        : null,
);

const introComplete = computed(
    () =>
        !started.value &&
        !typing.value &&
        visibleCount.value >= script.value.length,
);

const inputReady = computed(
    () =>
        started.value &&
        !typing.value &&
        visibleCount.value >= script.value.length &&
        history.value.length < questions.length,
);

const canGoBack = computed(
    () =>
        started.value &&
        history.value.length > 0 &&
        !typing.value &&
        !form.processing,
);

const selectedCurrency = computed(
    () =>
        props.currencies.find((c) => c.value === form.currency) ??
        props.currencies[0],
);
const currencySymbol = computed(() => selectedCurrency.value?.symbol ?? '₱');

const selectedWalletType = computed(
    () =>
        walletTypes.find((type) => type.value === form.account_type) ??
        walletTypes[0],
);

const questionHint = (key?: AnswerKey): string | undefined =>
    questions.find((question) => question.key === key)?.hint;

const sanitizeAmount = (raw: string): string => {
    let value = raw.replace(/[^0-9.]/g, '');
    const firstDot = value.indexOf('.');

    if (firstDot !== -1) {
        value =
            value.slice(0, firstDot + 1) +
            value.slice(firstDot + 1).replace(/\./g, '');
        const [intPart, decPart] = value.split('.');
        value = intPart + '.' + (decPart ?? '').slice(0, 2);
    }

    return value;
};

const formatAmount = (raw: string): string => {
    const amount = Number(sanitizeAmount(raw));

    return (Number.isNaN(amount) ? 0 : amount).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

const scrollToBottom = (): void => {
    void nextTick(() => {
        const el = threadRef.value;
        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    });
};

const stopReveal = (): void => {
    revealTimers.forEach((timer) => window.clearTimeout(timer));
    revealTimers = [];
    typing.value = false;
};

const skipTyping = (): void => {
    if (!typing.value) {
        return;
    }

    stopReveal();
    visibleCount.value = script.value.length;
    scrollToBottom();
};

const revealNew = (): void => {
    stopReveal();
    const target = script.value.length;
    const wait = (ms: number) => (prefersReducedMotion() ? 0 : ms);

    const step = (): void => {
        if (visibleCount.value >= target) {
            typing.value = false;
            scrollToBottom();
            return;
        }

        const next = script.value[visibleCount.value];

        if (!next) {
            typing.value = false;
            return;
        }

        if (next.role === 'bot') {
            typing.value = true;
            scrollToBottom();
            revealTimers.push(
                window.setTimeout(
                    () => {
                        visibleCount.value++;
                        typing.value = false;
                        scrollToBottom();
                        revealTimers.push(window.setTimeout(step, wait(120)));
                    },
                    wait(next.delay ?? 600),
                ),
            );
        } else {
            visibleCount.value++;
            scrollToBottom();
            revealTimers.push(window.setTimeout(step, wait(120)));
        }
    };

    step();
};

watch(
    () => script.value.length,
    (newLength, oldLength) => {
        if (instantReveal) {
            instantReveal = false;
            visibleCount.value = newLength;
            return;
        }

        if (oldLength !== undefined && newLength <= oldLength) {
            stopReveal();
            visibleCount.value = Math.min(visibleCount.value, newLength);
            scrollToBottom();
            return;
        }

        revealNew();
    },
    { immediate: true },
);

watch(inputReady, (ready) => {
    if (!ready) {
        return;
    }

    scrollToBottom();

    if (currentQuestion.value?.inputMode !== 'chips') {
        void nextTick(() => inputRef.value?.focus());
    }
});

const setOptionalField = (
    key: 'monthly_income' | 'monthly_budget',
    value: string,
): void => {
    if (key === 'monthly_income') {
        form.monthly_income = value;
    } else {
        form.monthly_budget = value;
    }
};

const fail = (message: string): void => {
    error.value = message;
    errorTick.value++;
    haptic.error();
};

const start = (): void => {
    if (!introComplete.value) {
        return;
    }
    error.value = '';
    haptic.light();
    started.value = true;
};

const skipSetup = (): void => {
    if (skipping.value) {
        return;
    }

    haptic.light();
    skipping.value = true;
    draft.value = null;
    router.post(
        complete.url(),
        {},
        {
            onFinish: () => {
                skipping.value = false;
            },
        },
    );
};

const submitAnswer = (rawValue?: string, skipped = false): void => {
    const question = currentQuestion.value;

    if (!inputReady.value || !question || form.processing) {
        return;
    }

    form.clearErrors();
    error.value = '';

    const raw = (rawValue ?? answer.value).trim();
    let label = '';
    let stored = raw;
    let icon: Component | undefined;

    if (question.key === 'wallet_name') {
        if (!raw) {
            fail('Give your wallet a name to continue.');
            return;
        }
        stored = raw.slice(0, 100);
        form.account_name = stored;
        label = stored;
    } else if (question.key === 'wallet_type') {
        const type = walletTypes.find((item) => item.value === raw);
        if (!type) {
            fail('Pick a wallet type to continue.');
            return;
        }
        form.account_type = type.value;
        stored = type.value;
        label = type.label;
        icon = type.icon;
    } else if (question.key === 'balance') {
        const clean = sanitizeAmount(raw);
        const amount = Number(clean);
        if (clean === '' || Number.isNaN(amount) || amount < 0) {
            fail('Enter an opening balance of 0 or more.');
            return;
        }
        form.initial_balance = clean;
        stored = clean;
        label = `${currencySymbol.value}${formatAmount(clean)}`;
    } else if (
        question.key === 'monthly_income' ||
        question.key === 'monthly_budget'
    ) {
        if (skipped || raw === '') {
            setOptionalField(question.key, '');
            stored = '';
            label = question.skipLabel ?? 'Skip for now';
        } else {
            const clean = sanitizeAmount(raw);
            const amount = Number(clean);
            if (clean === '' || Number.isNaN(amount) || amount < 0) {
                fail('Enter an amount of 0 or more, or skip.');
                return;
            }
            setOptionalField(question.key, clean);
            stored = clean;
            label = `${currencySymbol.value}${formatAmount(clean)}`;
        }
    }

    haptic.light();
    answer.value = '';
    history.value.push({ key: question.key, label, raw: stored, icon });
};

/**
 * Jump back to an earlier answer. Everything after it is dropped and the
 * form fields are replayed from the answers that remain.
 */
const editAnswer = (index: number): void => {
    if (!canGoBack.value || index < 0 || index >= history.value.length) {
        return;
    }

    const entry = history.value[index];
    const remaining = history.value.slice(0, index);

    form.clearErrors();
    error.value = '';

    form.account_name = 'Main Wallet';
    form.account_type = 'cash';
    form.initial_balance = '0';
    form.monthly_income = '';
    form.monthly_budget = '';

    for (const kept of remaining) {
        if (kept.key === 'wallet_name') {
            form.account_name = kept.raw;
        } else if (kept.key === 'wallet_type') {
            form.account_type = kept.raw;
        } else if (kept.key === 'balance') {
            form.initial_balance = kept.raw;
        } else if (kept.key === 'monthly_income') {
            form.monthly_income = kept.raw;
        } else if (kept.key === 'monthly_budget') {
            form.monthly_budget = kept.raw;
        }
    }

    haptic.light();
    history.value = remaining;
    answer.value = entry.raw;
};

const goBack = (): void => {
    if (!canGoBack.value) {
        return;
    }

    editAnswer(history.value.length - 1);
};

const finish = (): void => {
    if (form.processing) {
        return;
    }

    haptic.medium();
    error.value = '';
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            draft.value = null;
        },
        onError: (errors) => {
            const fieldToKey: Record<string, AnswerKey> = {
                account_name: 'wallet_name',
                account_type: 'wallet_type',
                initial_balance: 'balance',
                currency: 'balance',
                monthly_income: 'monthly_income',
                monthly_budget: 'monthly_budget',
            };
            let targetIndex = questions.length;

            for (const [field, key] of Object.entries(fieldToKey)) {
                if (errors[field]) {
                    const index = questions.findIndex(
                        (question) => question.key === key,
                    );
                    if (index >= 0 && index < targetIndex) {
                        targetIndex = index;
                    }
                }
            }

            if (targetIndex < questions.length) {
                history.value = history.value.slice(0, targetIndex);
                answer.value = '';
                fail(
                    Object.values(errors)[0] ??
                        'Could not save your setup. Please try again.',
                );
            }
        },
    });
};

const onAnswerInput = (event: Event): void => {
    const value = (event.target as HTMLInputElement).value;
    answer.value =
        currentQuestion.value?.inputMode === 'decimal'
            ? sanitizeAmount(value)
            : value;
    error.value = '';
};

onBeforeUnmount(() => {
    stopReveal();
});
</script>

<template>
    <Head title="Set up your workspace" />

    <div
        class="relative flex h-dvh flex-col overflow-hidden bg-background text-foreground"
    >
        <main
            class="relative z-10 mx-auto flex min-h-0 w-full max-w-md flex-1 flex-col px-4 sm:px-6"
        >
            <div
                ref="threadRef"
                class="chat-thread flex-1 overflow-y-auto"
                aria-live="polite"
                @click="skipTyping"
            >
                <div
                    class="flex min-h-full flex-col justify-center py-6 sm:py-10"
                >
                    <!-- Sender -->
                    <div class="mb-5 flex items-baseline gap-2 pl-9">
                        <span class="text-[13px] font-semibold text-foreground"
                            >Fin</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >Setup assistant</span
                        >
                        <span class="ml-auto text-xs text-muted-foreground"
                            >Just now</span
                        >
                    </div>

                    <template v-for="item in visibleItems" :key="item.id">
                        <!-- Bot message -->
                        <div
                            v-if="item.role === 'bot'"
                            class="chat-bubble mb-3 flex items-end gap-2"
                        >
                            <div class="w-7 shrink-0">
                                <div
                                    v-if="showAvatar(item.id)"
                                    class="relative flex size-7 items-center justify-center rounded-full bg-white p-1.5 ring-1 ring-black/10 dark:ring-white/15"
                                    aria-hidden="true"
                                >
                                    <AppLogoIcon class="size-full" />
                                    <span
                                        class="absolute -right-0.5 -bottom-0.5 size-2 rounded-full bg-emerald-400 ring-2 ring-background"
                                    />
                                </div>
                            </div>

                            <!-- Summary -->
                            <div
                                v-if="item.kind === 'summary'"
                                class="w-full rounded-[18px] bg-black/[0.045] p-4 sm:p-5 dark:bg-white/[0.06]"
                            >
                                <p
                                    class="text-[15px] leading-relaxed text-foreground/90"
                                >
                                    All set,
                                    <span
                                        class="inline-flex items-center rounded-full bg-primary/10 px-2 py-0.5 text-[13px] font-semibold text-primary"
                                        >{{ firstName }}</span
                                    >. Here is your workspace:
                                </p>

                                <div
                                    class="mt-4 rounded-xl bg-background/60 p-4 dark:bg-black/25"
                                >
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-black/[0.06] text-foreground dark:bg-white/10"
                                        >
                                            <component
                                                :is="selectedWalletType.icon"
                                                class="size-4.5"
                                            />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="truncate text-sm font-bold"
                                            >
                                                {{
                                                    form.account_name.trim() ||
                                                    'Your Wallet'
                                                }}
                                            </p>
                                            <p
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                {{ selectedWalletType.label }} ·
                                                {{ form.currency }}
                                            </p>
                                        </div>
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-1 text-[10px] font-semibold text-emerald-600 dark:text-emerald-400"
                                        >
                                            <CheckCircle2 class="size-3" />
                                            Ready
                                        </span>
                                    </div>

                                    <div class="mt-4">
                                        <p
                                            class="truncate font-mono text-xl font-semibold tracking-tight tabular-nums"
                                        >
                                            {{ currencySymbol
                                            }}{{
                                                formatAmount(
                                                    form.initial_balance || '0',
                                                )
                                            }}
                                        </p>
                                        <p
                                            class="text-[11px] text-muted-foreground"
                                        >
                                            Opening balance
                                        </p>
                                    </div>

                                    <div
                                        v-if="
                                            form.monthly_income !== '' ||
                                            form.monthly_budget !== ''
                                        "
                                        class="mt-3 space-y-2 border-t border-border/40 pt-3"
                                    >
                                        <div
                                            v-if="form.monthly_income !== ''"
                                            class="flex items-center justify-between gap-3 text-xs"
                                        >
                                            <span
                                                class="inline-flex items-center gap-1.5 text-muted-foreground"
                                            >
                                                <TrendingUp class="size-3.5" />
                                                Monthly income
                                            </span>
                                            <span
                                                class="font-mono font-semibold text-primary"
                                                >+{{ currencySymbol
                                                }}{{
                                                    formatAmount(
                                                        form.monthly_income,
                                                    )
                                                }}</span
                                            >
                                        </div>

                                        <div
                                            v-if="form.monthly_budget !== ''"
                                            class="flex items-center justify-between gap-3 text-xs"
                                        >
                                            <span
                                                class="inline-flex items-center gap-1.5 text-muted-foreground"
                                            >
                                                <Target class="size-3.5" />
                                                Monthly budget
                                            </span>
                                            <span
                                                class="font-mono font-semibold"
                                                >{{ currencySymbol
                                                }}{{
                                                    formatAmount(
                                                        form.monthly_budget,
                                                    )
                                                }}</span
                                            >
                                        </div>
                                    </div>
                                </div>

                                <p
                                    class="mt-3 text-[11px] leading-relaxed text-muted-foreground"
                                >
                                    Default expense and income categories are
                                    added automatically. You can change
                                    everything later.
                                </p>

                                <p
                                    v-if="error"
                                    class="animate-shake mt-3 rounded-xl border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-medium text-destructive"
                                    role="alert"
                                >
                                    {{ error }}
                                </p>

                                <div
                                    class="mt-4 flex flex-wrap items-center gap-2"
                                >
                                    <button
                                        type="button"
                                        :disabled="form.processing"
                                        class="inline-flex items-center gap-2 rounded-full bg-foreground px-5 py-2.5 text-sm font-semibold text-background transition-opacity hover:opacity-90 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                                        @click="finish"
                                    >
                                        {{
                                            form.processing
                                                ? 'Setting things up…'
                                                : 'Finish setup'
                                        }}
                                        <CheckCircle2
                                            v-if="!form.processing"
                                            class="size-4"
                                        />
                                    </button>
                                    <button
                                        v-if="!form.processing"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-border/70 px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-black/[0.04] dark:hover:bg-white/[0.06]"
                                        @click="goBack"
                                    >
                                        <ArrowLeft class="size-4" />
                                        Make a change
                                    </button>
                                </div>
                            </div>

                            <!-- Normal bubble -->
                            <div
                                v-else
                                class="max-w-[85%] rounded-[18px] bg-black/[0.045] px-4 py-3 text-[15px] leading-relaxed text-foreground/90 dark:bg-white/[0.06]"
                            >
                                <template v-if="item.segments">
                                    <template
                                        v-for="(
                                            segment, index
                                        ) in item.segments"
                                        :key="index"
                                    >
                                        <span v-if="segment.kind === 'text'">{{
                                            segment.text
                                        }}</span>
                                        <span
                                            v-else
                                            :class="[
                                                'mx-0.5 inline-flex translate-y-px items-center gap-1 rounded-md px-1.5 py-0.5 text-[12.5px] font-semibold',
                                                chipToneClasses[segment.tone],
                                            ]"
                                        >
                                            <component
                                                :is="segment.icon"
                                                v-if="segment.icon"
                                                class="size-3"
                                            />
                                            {{ segment.label }}
                                        </span>
                                    </template>
                                </template>
                                <template v-else>{{ item.text }}</template>
                                <p
                                    v-if="
                                        item.kind === 'question' &&
                                        questionHint(item.questionKey)
                                    "
                                    class="mt-1.5 text-xs leading-relaxed text-muted-foreground"
                                >
                                    {{ questionHint(item.questionKey) }}
                                </p>
                            </div>
                        </div>

                        <!-- User message (tap to edit) -->
                        <div v-else class="chat-bubble mb-3 flex justify-end">
                            <button
                                type="button"
                                :disabled="!canGoBack"
                                :aria-label="`Change answer: ${item.text}`"
                                class="group flex max-w-[85%] items-center gap-1.5 rounded-[18px] bg-black/[0.08] px-4 py-3 text-left text-[15px] leading-relaxed font-medium text-foreground transition-colors hover:bg-black/[0.12] disabled:cursor-default dark:bg-white/[0.12] dark:hover:bg-white/[0.16]"
                                @click="editAnswer(item.historyIndex ?? -1)"
                            >
                                <component
                                    :is="item.icon"
                                    v-if="item.icon"
                                    class="size-3.5 shrink-0 opacity-70"
                                />
                                <span>{{ item.text }}</span>
                                <Pencil
                                    class="size-3 shrink-0 opacity-35 transition-opacity group-hover:opacity-70 group-focus-visible:opacity-70"
                                />
                            </button>
                        </div>
                    </template>

                    <!-- Typing indicator -->
                    <div v-if="typing" class="flex items-end gap-2">
                        <div class="w-7 shrink-0">
                            <div
                                class="relative flex size-7 items-center justify-center rounded-full bg-white p-1.5 ring-1 ring-black/10 dark:ring-white/15"
                                aria-hidden="true"
                            >
                                <AppLogoIcon class="size-full" />
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 size-2 rounded-full bg-emerald-400 ring-2 ring-background"
                                />
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-1 rounded-[18px] bg-black/[0.045] px-4 py-3.5 dark:bg-white/[0.06]"
                            aria-label="Fin is typing"
                        >
                            <span class="typing-dot" />
                            <span
                                class="typing-dot"
                                style="animation-delay: 0.15s"
                            />
                            <span
                                class="typing-dot"
                                style="animation-delay: 0.3s"
                            />
                        </div>
                    </div>

                    <!-- Composer -->
                    <div class="relative z-10 pt-2 pb-4">
                        <div
                            v-if="!started"
                            class="flex flex-wrap items-center justify-center gap-2.5"
                        >
                            <button
                                v-if="introComplete"
                                type="button"
                                :disabled="skipping"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-border/70 px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:bg-black/[0.04] active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60 dark:hover:bg-white/[0.06]"
                                @click="skipSetup"
                            >
                                {{ skipping ? 'One moment…' : 'Skip for now' }}
                            </button>
                            <button
                                v-if="introComplete"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition-opacity hover:opacity-90 active:scale-[0.98]"
                                @click="start"
                            >
                                Let's get started
                                <ArrowRight class="size-4" />
                            </button>
                        </div>

                        <div
                            v-else-if="currentQuestion && inputReady"
                            class="space-y-3"
                        >
                            <!-- Currency selector on the balance step -->
                            <div
                                v-if="currentQuestion.key === 'balance'"
                                class="flex flex-wrap items-center justify-center gap-1.5"
                            >
                                <button
                                    v-for="currency in props.currencies"
                                    :key="currency.value"
                                    type="button"
                                    :aria-pressed="
                                        form.currency === currency.value
                                    "
                                    :class="[
                                        'min-h-9 rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors',
                                        form.currency === currency.value
                                            ? 'border-transparent bg-foreground text-background'
                                            : 'border-border/70 text-muted-foreground hover:text-foreground',
                                    ]"
                                    @click="form.currency = currency.value"
                                >
                                    {{ currency.symbol }} {{ currency.value }}
                                </button>
                            </div>

                            <!-- Text / amount input -->
                            <form
                                v-if="currentQuestion.inputMode !== 'chips'"
                                :class="[
                                    'flex items-center gap-2 rounded-2xl bg-black/[0.045] p-1.5 pl-3 transition-shadow dark:bg-white/[0.06]',
                                    error ? 'ring-1 ring-destructive/50' : '',
                                ]"
                                @submit.prevent="submitAnswer()"
                            >
                                <span
                                    v-if="
                                        currentQuestion.inputMode === 'decimal'
                                    "
                                    class="text-sm font-semibold text-muted-foreground"
                                >
                                    {{ currencySymbol }}
                                </span>
                                <input
                                    ref="inputRef"
                                    :value="answer"
                                    :inputmode="
                                        currentQuestion.inputMode === 'decimal'
                                            ? 'decimal'
                                            : 'text'
                                    "
                                    :placeholder="currentQuestion.placeholder"
                                    :aria-label="currentQuestion.prompt"
                                    :maxlength="
                                        currentQuestion.key === 'wallet_name'
                                            ? 100
                                            : undefined
                                    "
                                    autocomplete="off"
                                    enterkeyhint="send"
                                    class="h-10 min-w-0 flex-1 bg-transparent px-2 text-[15px] font-medium text-foreground outline-none placeholder:font-normal placeholder:text-muted-foreground/60"
                                    @input="onAnswerInput"
                                    @focus="scrollToBottom()"
                                />
                                <button
                                    type="submit"
                                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-foreground text-background transition-opacity hover:opacity-90 active:scale-[0.97]"
                                    aria-label="Send answer"
                                >
                                    <ArrowUp class="size-4" />
                                </button>
                            </form>

                            <!-- Quick replies -->
                            <div
                                v-if="currentQuestion.chips?.length"
                                class="flex flex-wrap justify-center gap-2"
                                role="group"
                                aria-label="Quick replies"
                            >
                                <button
                                    v-for="chip in currentQuestion.chips"
                                    :key="chip.value"
                                    type="button"
                                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-border/70 px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-black/[0.04] active:scale-[0.98] dark:hover:bg-white/[0.06]"
                                    @click="submitAnswer(chip.value)"
                                >
                                    <component
                                        :is="chip.icon"
                                        v-if="chip.icon"
                                        class="size-4"
                                    />
                                    {{ chip.label }}
                                </button>
                            </div>

                            <div class="flex items-center justify-between px-1">
                                <div class="flex flex-1 justify-start">
                                    <button
                                        v-if="canGoBack"
                                        type="button"
                                        class="inline-flex min-h-10 items-center gap-1 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                                        @click="goBack"
                                    >
                                        <ArrowLeft class="size-3.5" />
                                        Back
                                    </button>
                                </div>

                                <div
                                    class="flex items-center gap-1.5"
                                    role="img"
                                    :aria-label="`Step ${Math.min(history.length + 1, questions.length)} of ${questions.length}`"
                                >
                                    <span
                                        v-for="(question, index) in questions"
                                        :key="question.key"
                                        :class="[
                                            'h-1 rounded-full transition-all duration-300',
                                            index < history.length
                                                ? 'w-1.5 bg-foreground/50'
                                                : index === history.length
                                                  ? 'w-4 bg-foreground'
                                                  : 'w-1.5 bg-border',
                                        ]"
                                    />
                                </div>

                                <div class="flex flex-1 justify-end">
                                    <button
                                        v-if="currentQuestion.skippable"
                                        type="button"
                                        class="text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                                        @click="submitAnswer('', true)"
                                    >
                                        Skip for now
                                    </button>
                                </div>
                            </div>

                            <p
                                v-if="error"
                                :key="errorTick"
                                class="animate-shake text-center text-xs font-medium text-destructive"
                                role="alert"
                            >
                                {{ error }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>

<style scoped>
.chat-thread {
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.chat-thread::-webkit-scrollbar {
    display: none;
}

.chat-bubble {
    animation: chat-bubble-in 240ms cubic-bezier(0.23, 1, 0.32, 1) backwards;
}

@keyframes chat-bubble-in {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.animate-shake {
    animation: shake 320ms cubic-bezier(0.36, 0.07, 0.19, 0.97);
}

@keyframes shake {
    10%,
    90% {
        transform: translateX(-1px);
    }
    20%,
    80% {
        transform: translateX(2px);
    }
    30%,
    50%,
    70% {
        transform: translateX(-3px);
    }
    40%,
    60% {
        transform: translateX(3px);
    }
}

.typing-dot {
    display: inline-block;
    width: 6px;
    height: 6px;
    border-radius: 9999px;
    background: var(--muted-foreground);
    animation: typing-bounce 1s infinite ease-in-out;
}

@keyframes typing-bounce {
    0%,
    60%,
    100% {
        transform: translateY(0);
        opacity: 0.45;
    }
    30% {
        transform: translateY(-4px);
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .chat-bubble {
        animation: none;
    }
    .typing-dot {
        animation: none;
    }
    .animate-shake {
        animation: none;
    }
}
</style>
