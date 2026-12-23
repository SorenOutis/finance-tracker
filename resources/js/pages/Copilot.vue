<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    Bot,
    CheckCircle2,
    Copy,
    Lightbulb,
    MessageSquarePlus,
    Search,
    Send,
    Sparkles,
    Trash2,
    WifiOff,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useConfirm } from '@/composables/useConfirm';
import { useHaptic } from '@/composables/useHaptic';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    analytics,
    assets,
    bills,
    dashboard,
    forecast,
    incomes,
    payday,
    simulator,
    wallets,
} from '@/routes';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface ReplyMetadata {
    answer?: string;
    explanation?: string;
    figures?: { label: string; value: string }[];
    actions?: string[];
    risks?: string[];
    suggested_questions?: string[];
    source?: 'ai' | 'offline';
    grounded_on?: string[];
    disclaimer?: string;
    notice?: string | null;
    period?: string | null;
    assumptions?: string[];
    supporting_records?: Record<string, unknown>[];
    intent?: string;
    fallback_reason?: string | null;
}

interface ChatMessage {
    id: number;
    role: 'user' | 'assistant';
    content: string;
    metadata?: ReplyMetadata | null;
    created_at?: string | null;
}

interface ConversationSummary {
    id: number;
    title: string;
    updated_at?: string;
    preview?: string | null;
}

interface Props {
    conversations: ConversationSummary[];
    activeConversation: {
        id: number;
        title?: string | null;
        messages: ChatMessage[];
    } | null;
    suggestedQuestions: string[];
    aiEnabled: boolean;
    aiStatus?: {
        configured: boolean;
        source: string;
        model: string;
        daily_used: number;
        daily_message_limit: number;
        daily_remaining: number;
    };
    overview: {
        balance: number;
        month_net: number;
        projected_month_net?: number;
    };
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Copilot', href: '/copilot' }];

const { addToast } = useToast();
const { confirm } = useConfirm();
const { medium: hapticMedium } = useHaptic();

const draft = ref('');
const processing = ref(false);
const messagesContainer = ref<HTMLElement | null>(null);
const composerInput = ref<HTMLTextAreaElement | null>(null);
const messages = computed(() => props.activeConversation?.messages ?? []);

// Show the user's message immediately while the reply is generated, so
// sending feels instant instead of waiting for the server round-trip.
const optimisticMessage = ref<ChatMessage | null>(null);
const renderedMessages = computed(() =>
    optimisticMessage.value
        ? [...messages.value, optimisticMessage.value]
        : messages.value,
);

// ---------------------------------------------------------------------------
// Scrolling: keep the chat pinned to the latest message unless the user
// scrolled up; offer a jump-to-latest affordance instead of yanking them down.
// ---------------------------------------------------------------------------
const isPinnedToBottom = ref(true);

const onMessagesScroll = () => {
    const el = messagesContainer.value;
    if (!el) return;
    isPinnedToBottom.value =
        el.scrollHeight - el.scrollTop - el.clientHeight < 48;
};

const scrollMessagesToBottom = (behavior: ScrollBehavior = 'auto') => {
    const el = messagesContainer.value;
    if (!el) return;
    if (behavior === 'smooth') {
        el.scrollTo({ top: el.scrollHeight, behavior });
    } else {
        el.scrollTop = el.scrollHeight;
    }
};

const jumpToLatest = () => {
    isPinnedToBottom.value = true;
    scrollMessagesToBottom('smooth');
};

watch(
    () => props.activeConversation?.id,
    () => {
        isPinnedToBottom.value = true;
        nextTick(() => scrollMessagesToBottom());
    },
    { immediate: true },
);

watch(
    () => renderedMessages.value.length,
    () => {
        if (isPinnedToBottom.value) {
            nextTick(() => scrollMessagesToBottom());
        }
    },
);

// ---------------------------------------------------------------------------
// Typewriter reveal for freshly received assistant answers.
// ---------------------------------------------------------------------------
const typingMessageId = ref<number | null>(null);
const typedText = ref('');
const pendingTyping = ref(false);
let typingTimer: ReturnType<typeof setInterval> | null = null;

const prefersReducedMotion = () =>
    typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const stopTyping = () => {
    if (typingTimer) {
        clearInterval(typingTimer);
        typingTimer = null;
    }
    typingMessageId.value = null;
    typedText.value = '';
};

const isTyping = (message: ChatMessage) => typingMessageId.value === message.id;

const startTyping = (message: ChatMessage) => {
    const full = message.metadata?.answer || message.content || '';
    if (!full || prefersReducedMotion()) return;

    typingMessageId.value = message.id;
    typedText.value = '';

    const tick = () => {
        const remaining = full.length - typedText.value.length;
        if (remaining <= 0) {
            stopTyping();
            return;
        }
        const chunk = Math.min(remaining, 2 + Math.floor(Math.random() * 4));
        typedText.value = full.slice(0, typedText.value.length + chunk);
        if (isPinnedToBottom.value) scrollMessagesToBottom();
    };

    typingTimer = setInterval(tick, 20);
    tick();
};

watch(
    () =>
        props.activeConversation?.messages
            .map((message) => message.id)
            .join(','),
    () => {
        // Real data arrived - drop the optimistic bubble.
        optimisticMessage.value = null;
        if (!pendingTyping.value) return;
        pendingTyping.value = false;
        const last = props.activeConversation?.messages.at(-1);
        if (last?.role === 'assistant') startTyping(last);
    },
);

onBeforeUnmount(stopTyping);

// ---------------------------------------------------------------------------
// Formatting helpers
// ---------------------------------------------------------------------------
const formatTime = (iso?: string | null) =>
    iso
        ? new Date(iso).toLocaleTimeString(undefined, {
              hour: 'numeric',
              minute: '2-digit',
          })
        : '';

const relativeTime = (iso?: string) => {
    if (!iso) return '';
    const date = new Date(iso);
    const minutes = Math.floor((Date.now() - date.getTime()) / 60000);
    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes}m`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours}h`;
    const days = Math.floor(hours / 24);
    if (days === 1) return 'Yesterday';
    if (days < 7) return `${days}d`;
    return date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
};

const startOfDay = (date: Date) =>
    new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();

const dayLabel = (message: ChatMessage) => {
    if (!message.created_at) return null;
    const date = new Date(message.created_at);
    const diffDays = Math.round(
        (startOfDay(new Date()) - startOfDay(date)) / 86400000,
    );
    if (diffDays === 0) return 'Today';
    if (diffDays === 1) return 'Yesterday';
    return date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
};

const shouldShowDay = (index: number) => {
    const current = renderedMessages.value[index];
    if (!current?.created_at) return false;
    if (index === 0) return true;
    const previous = renderedMessages.value[index - 1];
    if (!previous?.created_at) return true;
    return (
        new Date(previous.created_at).toDateString() !==
        new Date(current.created_at).toDateString()
    );
};

// ---------------------------------------------------------------------------
// Follow-up suggestions after the latest answer
// ---------------------------------------------------------------------------
interface FollowUp {
    label: string;
    question?: string;
    href?: string;
}

const followUps = (message: ChatMessage): FollowUp[] => {
    switch (message.metadata?.intent) {
        case 'spending':
            return [
                {
                    label: 'What should I reduce?',
                    question: 'What expenses should I reduce?',
                },
                { label: 'Open Analytics', href: analytics().url },
            ];
        case 'savings':
            return [
                {
                    label: 'How can I save more?',
                    question: 'How can I save more this month?',
                },
                { label: 'Open Wallets', href: wallets().url },
            ];
        case 'forecast':
            return [
                {
                    label: 'When is payday?',
                    question: 'When is my next payday?',
                },
                { label: 'Open Forecast', href: forecast().url },
            ];
        case 'recurring':
            return [
                {
                    label: 'What bills are due?',
                    question: 'What bills are due this month?',
                },
                { label: 'Open Bills', href: bills().url },
            ];
        case 'payday':
            return [
                {
                    label: 'What is safe to spend?',
                    question:
                        'How much can I safely spend until my next payday?',
                },
                { label: 'Open Payday', href: payday().url },
            ];
        case 'debts':
            return [
                {
                    label: 'Snowball or avalanche?',
                    question: 'Should I pay debts with snowball or avalanche?',
                },
                { label: 'Open Assets', href: assets().url },
            ];
        case 'income':
            return [
                {
                    label: 'What are my bills?',
                    question: 'How much are my bills this month?',
                },
                { label: 'Open Incomes', href: incomes().url },
            ];
        case 'affordability':
            return [
                { label: 'Pull up my wallets', href: wallets().url },
                {
                    label: 'What is safe to spend?',
                    question:
                        'How much can I safely spend until my next payday?',
                },
            ];
        case 'simulation':
            return [{ label: 'Try the simulator', href: simulator().url }];
        case 'budget':
        case 'comparison':
            return [{ label: 'Open Analytics', href: analytics().url }];
        default:
            return [
                {
                    label: 'Where does my money go?',
                    question: 'Where does most of my money go?',
                },
                { label: 'Open Dashboard', href: dashboard().url },
            ];
    }
};

const showFollowUps = (message: ChatMessage, index: number) =>
    message.role === 'assistant' &&
    index === renderedMessages.value.length - 1 &&
    !isTyping(message) &&
    !processing.value;

// ---------------------------------------------------------------------------
// Conversations sidebar
// ---------------------------------------------------------------------------
const conversationSearch = ref('');

const filteredConversations = computed(() => {
    const query = conversationSearch.value.trim().toLowerCase();
    if (!query) return props.conversations;
    return props.conversations.filter(
        (conversation) =>
            (conversation.title || '').toLowerCase().includes(query) ||
            (conversation.preview || '').toLowerCase().includes(query),
    );
});

const quotaPercent = computed(() => {
    if (!props.aiStatus) return 0;
    const limit = Math.max(1, props.aiStatus.daily_message_limit);
    return Math.min(100, (props.aiStatus.daily_used / limit) * 100);
});

// ---------------------------------------------------------------------------
// Composer
// ---------------------------------------------------------------------------
const resizeComposer = () => {
    const el = composerInput.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 112)}px`;
};

const resetComposer = () => {
    draft.value = '';
    nextTick(() => {
        if (composerInput.value) composerInput.value.style.height = 'auto';
    });
};

const copyMessage = async (message: ChatMessage) => {
    const answer = message.metadata?.answer || message.content;
    const explanation = message.metadata?.explanation;
    const text = explanation ? `${answer}\n\n${explanation}` : answer;
    try {
        await navigator.clipboard.writeText(text);
        addToast({ type: 'success', title: 'Copied to clipboard' });
    } catch {
        addToast({ type: 'error', title: 'Could not copy the answer' });
    }
};

const send = (text?: string) => {
    const message = (text ?? draft.value).trim();
    if (!message || processing.value) return;

    hapticMedium();
    stopTyping();
    pendingTyping.value = true;
    isPinnedToBottom.value = true;
    optimisticMessage.value = {
        id: -Date.now(),
        role: 'user',
        content: message,
        created_at: new Date().toISOString(),
    };

    router.post(
        '/copilot/messages',
        {
            message,
            conversation_id: props.activeConversation?.id ?? null,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                processing.value = true;
            },
            onFinish: () => {
                processing.value = false;
                nextTick(() => {
                    pendingTyping.value = false;
                    if (window.matchMedia?.('(pointer: fine)').matches) {
                        composerInput.value?.focus();
                    }
                });
            },
            onError: () => {
                pendingTyping.value = false;
                optimisticMessage.value = null;
            },
        },
    );

    if (!text) resetComposer();
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        send();
    }
};

const newChat = () => {
    stopTyping();
    resetComposer();
    router.get('/copilot', {}, { preserveState: true, preserveScroll: false });
};

const deleteConversation = async (conversation: ConversationSummary) => {
    const confirmed = await confirm({
        title: 'Delete conversation?',
        description: `“${conversation.title || 'New conversation'}” will be permanently deleted.`,
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete(`/copilot/conversations/${conversation.id}`, {
        preserveState: true,
        preserveScroll: true,
    });
};

const openConversation = (id: number) => {
    if (id === props.activeConversation?.id) return;
    stopTyping();
    router.get(
        '/copilot',
        { conversation: id },
        { preserveState: true, preserveScroll: true },
    );
};
</script>

<template>
    <Head title="AI Financial Copilot" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="copilot-page flex shrink-0 flex-col gap-3 overflow-hidden p-3 pb-28 sm:gap-4 sm:p-4 sm:pb-28 md:gap-5 md:p-6 lg:gap-6 lg:p-8"
        >
            <!-- Hero (hidden on phones so the chatbox keeps most of the screen) -->
            <div
                class="animate-fade-up stagger-1 relative hidden shrink-0 overflow-hidden rounded-3xl border border-border/50 bg-card p-3 sm:block sm:p-5"
            >
                <div
                    class="relative flex flex-col justify-between gap-2 sm:flex-row sm:items-center sm:gap-4"
                >
                    <div class="min-w-0 flex-1">
                        <h1
                            class="font-display text-lg font-semibold text-foreground sm:text-2xl"
                        >
                            AI Financial
                            <span class="text-primary">Copilot</span>
                        </h1>
                        <p
                            class="mt-0.5 text-[10px] font-medium text-muted-foreground sm:text-xs"
                        >
                            Answers grounded in your real records.
                        </p>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <Link
                            href="/settings/ai"
                            class="inline-flex max-w-full items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-bold transition-colors hover:border-primary/50"
                            :class="
                                aiEnabled
                                    ? 'border-primary/30 bg-primary/10 text-primary'
                                    : 'border-border/60 bg-muted/50 text-muted-foreground'
                            "
                        >
                            <component
                                :is="aiEnabled ? CheckCircle2 : WifiOff"
                                class="h-3 w-3 shrink-0"
                            />
                            <span class="truncate">
                                {{
                                    aiEnabled
                                        ? `AI connected${aiStatus?.model ? ` · ${aiStatus.model}` : ''}`
                                        : 'Offline calculations · Configure AI'
                                }}
                            </span>
                        </Link>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98]"
                            @click="newChat"
                        >
                            <MessageSquarePlus class="h-3.5 w-3.5" />
                            New chat
                        </button>
                    </div>
                </div>
            </div>

            <div
                class="grid min-h-0 flex-1 grid-rows-[auto_minmax(0,1fr)] gap-3 sm:gap-4 md:gap-6 lg:grid-cols-[270px_1fr] lg:grid-rows-1"
            >
                <!-- Conversations -->
                <aside
                    class="surface-card animate-fade-up stagger-2 flex min-h-0 shrink-0 flex-col overflow-hidden p-2.5 sm:p-4 lg:max-h-none lg:shrink"
                >
                    <div
                        class="mb-1.5 hidden shrink-0 items-center justify-between px-1 sm:mb-2 sm:flex"
                    >
                        <p
                            class="font-sans text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            Conversations
                        </p>
                        <span
                            v-if="conversations.length"
                            class="rounded-full bg-muted px-1.5 py-0.5 text-[9px] font-bold text-muted-foreground"
                        >
                            {{ conversations.length }}
                        </span>
                    </div>

                    <label
                        v-if="conversations.length"
                        for="conversation-search"
                        class="relative mb-2 hidden shrink-0 lg:block"
                    >
                        <span class="sr-only">Search conversations</span>
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            id="conversation-search"
                            v-model="conversationSearch"
                            type="search"
                            placeholder="Search"
                            class="w-full rounded-xl border border-border/50 bg-muted/40 py-1.5 pr-2.5 pl-8 text-[11px] text-foreground transition-shadow placeholder:text-muted-foreground/70 focus:border-primary/40 focus:ring-2 focus:ring-primary/10 focus:outline-none"
                        />
                    </label>

                    <div
                        v-if="filteredConversations.length"
                        class="scrollbar-hide flex max-h-[4.5rem] min-h-0 gap-2 overflow-x-auto pb-1 sm:max-h-28 lg:max-h-none lg:flex-1 lg:flex-col lg:overflow-x-hidden lg:overflow-y-auto lg:pb-0"
                    >
                        <div
                            v-for="conversation in filteredConversations"
                            :key="conversation.id"
                            class="group flex w-44 shrink-0 items-center gap-0.5 rounded-2xl transition-colors sm:w-48 lg:w-full"
                            :class="
                                activeConversation?.id === conversation.id
                                    ? 'bg-primary/10 ring-1 ring-primary/20'
                                    : 'hover:bg-muted/50'
                            "
                        >
                            <button
                                type="button"
                                class="min-w-0 flex-1 px-2.5 py-1.5 text-left sm:py-2"
                                @click="openConversation(conversation.id)"
                            >
                                <span
                                    class="flex items-baseline justify-between gap-2"
                                >
                                    <span
                                        class="truncate text-[11px] font-semibold"
                                        :class="
                                            activeConversation?.id ===
                                            conversation.id
                                                ? 'text-primary'
                                                : 'text-foreground'
                                        "
                                        >{{
                                            conversation.title ||
                                            'New conversation'
                                        }}</span
                                    >
                                    <span
                                        class="shrink-0 text-[8px] font-medium text-muted-foreground/70"
                                        >{{
                                            relativeTime(
                                                conversation.updated_at,
                                            )
                                        }}</span
                                    >
                                </span>
                                <span
                                    class="mt-0.5 block truncate text-[9px] text-muted-foreground"
                                    >{{
                                        conversation.preview ||
                                        'No messages yet'
                                    }}</span
                                >
                            </button>
                            <button
                                type="button"
                                class="mr-1 rounded-lg p-1.5 text-muted-foreground opacity-100 transition-colors hover:bg-destructive/10 hover:text-destructive lg:opacity-0 lg:group-hover:opacity-100"
                                :aria-label="`Delete ${conversation.title}`"
                                @click="deleteConversation(conversation)"
                            >
                                <Trash2 class="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                    <p
                        v-else-if="conversations.length"
                        class="px-1 py-2 text-[11px] text-muted-foreground"
                    >
                        No matches.
                    </p>
                    <p v-else class="px-1 text-[11px] text-muted-foreground">
                        No conversations yet.
                    </p>

                    <div
                        class="mt-3 hidden shrink-0 rounded-2xl border border-border/40 bg-muted/20 p-3 lg:block"
                    >
                        <p
                            class="text-[9px] font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            This month
                        </p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <div>
                                <p class="text-[8px] text-muted-foreground">
                                    Balance
                                </p>
                                <p class="font-mono text-[11px] font-bold">
                                    {{ formatCurrency(overview.balance) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[8px] text-muted-foreground">
                                    Net
                                </p>
                                <p
                                    class="font-mono text-[11px] font-bold"
                                    :class="
                                        overview.month_net >= 0
                                            ? 'text-fin-gain'
                                            : 'text-fin-loss'
                                    "
                                >
                                    {{ formatCurrency(overview.month_net) }}
                                </p>
                            </div>
                        </div>
                        <div
                            v-if="aiStatus"
                            class="mt-2 border-t border-border/40 pt-2"
                        >
                            <div
                                class="flex items-center justify-between text-[8px] text-muted-foreground"
                            >
                                <span>AI messages today</span>
                                <span
                                    >{{ aiStatus.daily_used }} /
                                    {{ aiStatus.daily_message_limit }}</span
                                >
                            </div>
                            <div
                                class="mt-1 h-1 overflow-hidden rounded-full bg-border/60"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-[width] duration-500"
                                    :style="{ width: quotaPercent + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </aside>

                <!-- Chat -->
                <section
                    class="surface-card animate-fade-up stagger-3 flex min-h-0 flex-col overflow-hidden"
                >
                    <header
                        class="flex shrink-0 items-center justify-between gap-2 border-b border-border/40 px-4 py-2.5"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary ring-1 ring-primary/15"
                            >
                                <Bot class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-xs font-bold text-foreground"
                                >
                                    {{
                                        activeConversation?.title ||
                                        'Financial Copilot'
                                    }}
                                </p>
                                <p
                                    class="text-[9px] font-medium text-muted-foreground"
                                >
                                    {{
                                        renderedMessages.length
                                            ? `${renderedMessages.length} messages`
                                            : 'Ask anything about your money'
                                    }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="flex h-9 w-9 items-center justify-center rounded-xl border border-border/60 text-muted-foreground transition-colors hover:text-primary active:scale-95 sm:hidden"
                            aria-label="New chat"
                            @click="newChat"
                        >
                            <MessageSquarePlus class="h-4 w-4" />
                        </button>
                    </header>

                    <div class="relative min-h-0 flex-1">
                        <div
                            ref="messagesContainer"
                            class="h-full space-y-4 overflow-y-auto overscroll-contain px-3 py-4 sm:px-5"
                            role="log"
                            aria-live="polite"
                            :aria-busy="processing"
                            @scroll.passive="onMessagesScroll"
                        >
                            <!-- Empty state -->
                            <div
                                v-if="!renderedMessages.length && !processing"
                                class="flex h-full flex-col items-center justify-center px-4 text-center"
                            >
                                <span
                                    class="mb-4 flex h-14 w-14 items-center justify-center rounded-[20px] bg-primary/10 text-primary ring-1 ring-primary/15"
                                >
                                    <Sparkles class="h-6 w-6" />
                                </span>
                                <h2
                                    class="text-[15px] font-bold text-foreground"
                                >
                                    Ask about your money
                                </h2>
                                <p
                                    class="mt-1 max-w-[280px] text-[11px] leading-relaxed text-muted-foreground"
                                >
                                    Spending, savings, bills, forecasts, or
                                    what-if scenarios.
                                </p>
                                <div
                                    class="mt-5 grid w-full max-w-[320px] grid-cols-1 gap-1.5"
                                >
                                    <button
                                        v-for="question in suggestedQuestions.slice(
                                            0,
                                            4,
                                        )"
                                        :key="question"
                                        type="button"
                                        class="flex items-center justify-between gap-2 rounded-2xl border border-border/60 bg-card px-3.5 py-2.5 text-left text-[11px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary active:scale-[0.99]"
                                        @click="send(question)"
                                    >
                                        <span class="truncate">{{
                                            question
                                        }}</span>
                                        <span
                                            class="shrink-0 text-muted-foreground"
                                            >→</span
                                        >
                                    </button>
                                </div>
                            </div>

                            <template
                                v-for="(message, index) in renderedMessages"
                                :key="message.id"
                            >
                                <!-- Day divider -->
                                <div
                                    v-if="shouldShowDay(index)"
                                    class="flex items-center justify-center pt-1"
                                >
                                    <span
                                        class="rounded-full bg-muted/60 px-2.5 py-0.5 text-[9px] font-semibold text-muted-foreground"
                                    >
                                        {{ dayLabel(message) }}
                                    </span>
                                </div>

                                <!-- User message -->
                                <div
                                    v-if="message.role === 'user'"
                                    class="animate-message-in flex justify-end"
                                >
                                    <div
                                        class="max-w-[85%] rounded-[20px] rounded-br-[6px] bg-primary px-4 py-2.5 text-[13px] leading-relaxed font-medium text-primary-foreground shadow-sm sm:max-w-[75%]"
                                        :title="formatTime(message.created_at)"
                                    >
                                        {{ message.content }}
                                    </div>
                                </div>

                                <!-- Assistant message -->
                                <div
                                    v-else
                                    class="animate-message-in flex gap-2.5"
                                >
                                    <span
                                        class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary ring-1 ring-primary/15"
                                    >
                                        <Bot class="h-3.5 w-3.5" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="max-w-[92%] rounded-[20px] rounded-bl-[6px] bg-muted/40 px-4 py-3 sm:max-w-[85%]"
                                        >
                                            <p
                                                class="text-[13px] leading-relaxed font-semibold text-foreground"
                                            >
                                                {{
                                                    isTyping(message)
                                                        ? typedText
                                                        : message.metadata
                                                              ?.answer ||
                                                          message.content
                                                }}<span
                                                    v-if="isTyping(message)"
                                                    class="typing-caret"
                                                    aria-hidden="true"
                                                ></span>
                                            </p>

                                            <template v-if="!isTyping(message)">
                                                <p
                                                    v-if="
                                                        message.metadata
                                                            ?.explanation
                                                    "
                                                    class="mt-1.5 text-[12px] leading-relaxed text-muted-foreground"
                                                >
                                                    {{
                                                        message.metadata
                                                            .explanation
                                                    }}
                                                </p>

                                                <!-- Provider / limit notice -->
                                                <p
                                                    v-if="
                                                        message.metadata?.notice
                                                    "
                                                    class="mt-2 flex items-start gap-1.5 rounded-xl border border-primary/20 bg-primary/[0.04] px-2.5 py-1.5 text-[9px] leading-snug font-semibold text-foreground"
                                                >
                                                    <AlertTriangle
                                                        class="mt-0.5 h-3 w-3 shrink-0 text-primary"
                                                    />
                                                    {{
                                                        message.metadata.notice
                                                    }}
                                                </p>

                                                <!-- Figures -->
                                                <div
                                                    v-if="
                                                        message.metadata
                                                            ?.figures?.length
                                                    "
                                                    class="mt-2.5 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-border/50 bg-border/40 sm:grid-cols-3"
                                                >
                                                    <div
                                                        v-for="figure in message
                                                            .metadata.figures"
                                                        :key="figure.label"
                                                        class="bg-card px-3 py-2"
                                                    >
                                                        <p
                                                            class="text-[9px] font-medium text-muted-foreground"
                                                        >
                                                            {{ figure.label }}
                                                        </p>
                                                        <p
                                                            class="font-mono text-[12px] font-bold break-words text-foreground"
                                                        >
                                                            {{ figure.value }}
                                                        </p>
                                                    </div>
                                                </div>

                                                <!-- Risks -->
                                                <div
                                                    v-if="
                                                        message.metadata?.risks
                                                            ?.length
                                                    "
                                                    class="mt-2 space-y-1"
                                                >
                                                    <p
                                                        v-for="risk in message
                                                            .metadata.risks"
                                                        :key="risk"
                                                        class="flex items-start gap-1.5 text-[10px] leading-snug text-fin-loss"
                                                    >
                                                        <AlertTriangle
                                                            class="mt-0.5 h-3 w-3 shrink-0"
                                                        />
                                                        {{ risk }}
                                                    </p>
                                                </div>

                                                <!-- Actions -->
                                                <div
                                                    v-if="
                                                        message.metadata
                                                            ?.actions?.length
                                                    "
                                                    class="mt-2 space-y-1"
                                                >
                                                    <p
                                                        v-for="action in message
                                                            .metadata.actions"
                                                        :key="action"
                                                        class="flex items-start gap-1.5 text-[10px] leading-snug text-foreground"
                                                    >
                                                        <Lightbulb
                                                            class="mt-0.5 h-3 w-3 shrink-0 text-primary"
                                                        />
                                                        {{ action }}
                                                    </p>
                                                </div>

                                                <!-- Assumptions -->
                                                <details
                                                    v-if="
                                                        message.metadata
                                                            ?.assumptions
                                                            ?.length
                                                    "
                                                    class="mt-2 rounded-xl border border-border/40 bg-card px-2.5 py-2"
                                                >
                                                    <summary
                                                        class="cursor-pointer text-[9px] font-bold text-muted-foreground"
                                                    >
                                                        Assumptions
                                                        {{
                                                            message.metadata
                                                                .assumptions
                                                                .length
                                                        }}
                                                    </summary>
                                                    <div
                                                        class="mt-1.5 space-y-1"
                                                    >
                                                        <p
                                                            v-for="assumption in message
                                                                .metadata
                                                                .assumptions"
                                                            :key="assumption"
                                                            class="flex items-start gap-1.5 text-[10px] leading-snug text-muted-foreground"
                                                        >
                                                            <span
                                                                class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-muted-foreground"
                                                            ></span>
                                                            {{ assumption }}
                                                        </p>
                                                    </div>
                                                </details>

                                                <!-- Supporting records -->
                                                <details
                                                    v-if="
                                                        message.metadata
                                                            ?.supporting_records
                                                            ?.length
                                                    "
                                                    class="mt-2 rounded-xl border border-border/40 bg-card px-2.5 py-2"
                                                >
                                                    <summary
                                                        class="cursor-pointer text-[9px] font-bold text-muted-foreground"
                                                    >
                                                        Supporting records
                                                        {{
                                                            message.metadata
                                                                .supporting_records
                                                                .length
                                                        }}
                                                    </summary>
                                                    <div
                                                        class="mt-1.5 space-y-1 text-[9px] leading-snug text-foreground"
                                                    >
                                                        <p
                                                            v-for="(
                                                                record, index
                                                            ) in message
                                                                .metadata
                                                                .supporting_records"
                                                            :key="index"
                                                            class="font-mono break-words"
                                                        >
                                                            {{
                                                                JSON.stringify(
                                                                    record,
                                                                )
                                                            }}
                                                        </p>
                                                    </div>
                                                </details>
                                            </template>
                                        </div>

                                        <!-- Meta footer -->
                                        <div
                                            class="mt-1 flex items-center gap-1.5 pl-1 text-[9px] text-muted-foreground/80"
                                        >
                                            <span class="font-medium">
                                                {{
                                                    message.metadata?.source ===
                                                    'ai'
                                                        ? 'AI + verified data'
                                                        : 'Verified calculations'
                                                }}
                                            </span>
                                            <span
                                                v-if="message.created_at"
                                                class="text-muted-foreground/50"
                                                >·</span
                                            >
                                            <span>{{
                                                formatTime(message.created_at)
                                            }}</span>
                                            <button
                                                type="button"
                                                class="ml-1 flex h-7 w-7 items-center justify-center rounded-full transition-colors hover:bg-muted hover:text-primary"
                                                aria-label="Copy answer"
                                                title="Copy answer"
                                                @click="copyMessage(message)"
                                            >
                                                <Copy class="h-3 w-3" />
                                            </button>
                                        </div>

                                        <!-- Contextual follow-ups -->
                                        <div
                                            v-if="showFollowUps(message, index)"
                                            class="mt-2 flex flex-wrap gap-1.5"
                                        >
                                            <button
                                                v-for="item in followUps(
                                                    message,
                                                )"
                                                :key="item.label"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-full border border-border/60 bg-card px-2.5 py-1 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary active:scale-[0.98]"
                                                @click="
                                                    item.question
                                                        ? send(item.question)
                                                        : item.href &&
                                                          router.visit(
                                                              item.href,
                                                          )
                                                "
                                            >
                                                {{ item.label }}
                                                <span
                                                    v-if="item.href"
                                                    class="text-muted-foreground"
                                                    >↗</span
                                                >
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- Typing indicator -->
                            <div
                                v-if="processing"
                                class="animate-message-in flex items-center gap-2.5"
                                role="status"
                                aria-label="Copilot is thinking"
                            >
                                <span
                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary ring-1 ring-primary/15"
                                >
                                    <Bot class="h-3.5 w-3.5" />
                                </span>
                                <div
                                    class="flex items-center gap-1 rounded-[20px] rounded-bl-[6px] bg-muted/40 px-4 py-3.5"
                                >
                                    <span class="typing-dot"></span>
                                    <span
                                        class="typing-dot"
                                        style="animation-delay: 0.15s"
                                    ></span>
                                    <span
                                        class="typing-dot"
                                        style="animation-delay: 0.3s"
                                    ></span>
                                </div>
                            </div>
                        </div>

                        <!-- Jump to latest -->
                        <Transition
                            enter-active-class="transition duration-150 ease-out"
                            enter-from-class="translate-y-1 opacity-0"
                            leave-active-class="transition duration-100"
                            leave-to-class="opacity-0"
                        >
                            <button
                                v-if="!isPinnedToBottom"
                                type="button"
                                aria-label="Scroll to latest message"
                                class="absolute right-3 bottom-3 flex h-9 w-9 items-center justify-center rounded-full border border-border/60 bg-card/90 text-foreground shadow-lg backdrop-blur transition-colors hover:text-primary active:scale-95"
                                @click="jumpToLatest"
                            >
                                <ArrowDown class="h-4 w-4" />
                            </button>
                        </Transition>
                    </div>

                    <!-- Composer -->
                    <div
                        class="shrink-0 border-t border-border/40 bg-card px-3 pt-2.5 pb-2.5 sm:px-4"
                    >
                        <div
                            v-if="
                                messages.length &&
                                !processing &&
                                suggestedQuestions.length
                            "
                            class="scrollbar-hide mb-2 flex gap-1.5 overflow-x-auto pb-0.5"
                        >
                            <button
                                v-for="question in suggestedQuestions.slice(
                                    2,
                                    6,
                                )"
                                :key="question"
                                type="button"
                                class="shrink-0 rounded-full border border-border/50 bg-muted/30 px-2.5 py-1 text-[9px] font-semibold text-muted-foreground transition-colors hover:border-primary/40 hover:text-primary"
                                @click="send(question)"
                            >
                                {{ question }}
                            </button>
                        </div>
                        <form
                            class="flex items-end gap-1.5 rounded-[22px] border border-border/70 bg-background py-1 pr-1 pl-1.5 transition-shadow focus-within:border-primary/40 focus-within:ring-2 focus-within:ring-primary/10"
                            @submit.prevent="send()"
                        >
                            <label for="copilot-input" class="sr-only"
                                >Ask the financial copilot</label
                            >
                            <textarea
                                id="copilot-input"
                                ref="composerInput"
                                v-model="draft"
                                rows="1"
                                maxlength="1000"
                                placeholder="Ask about your money…"
                                class="max-h-28 min-h-9 flex-1 resize-none border-0 bg-transparent px-2 py-2 text-[13px] leading-relaxed text-foreground placeholder:text-muted-foreground/60 focus:ring-0 focus:outline-none"
                                @input="resizeComposer"
                                @keydown="handleKeydown"
                            ></textarea>
                            <button
                                type="submit"
                                :disabled="processing || !draft.trim()"
                                aria-label="Send message"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-sm transition-all hover:bg-primary/90 active:scale-90 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground"
                            >
                                <Send class="h-4 w-4" />
                            </button>
                        </form>
                        <p
                            class="mt-1.5 text-center text-[9px] leading-snug text-muted-foreground"
                        >
                            {{
                                aiEnabled
                                    ? 'Uses your recorded data only.'
                                    : 'Offline mode — local calculations.'
                            }}
                            <Link
                                v-if="!aiEnabled"
                                href="/settings/ai"
                                class="font-bold text-primary hover:underline"
                                >Configure AI</Link
                            >
                        </p>
                    </div>
                </section>
            </div>

            <div class="hidden shrink-0 px-1 text-center sm:block">
                <Link
                    href="/insights"
                    class="text-[10px] font-semibold text-primary hover:underline"
                    >View all financial insights →</Link
                >
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Keep the Copilot page within the viewport so only the chat messages scroll. */
.copilot-page {
    height: calc(100svh - 3.5rem);
    height: calc(100dvh - 3.5rem);
}

/* Blinking caret while the answer is typed out. */
.typing-caret {
    display: inline-block;
    width: 1px;
    height: 0.85em;
    margin-left: 2px;
    vertical-align: text-bottom;
    background: currentColor;
    animation: caret-blink 1s steps(2, start) infinite;
}

@keyframes caret-blink {
    50% {
        opacity: 0;
    }
}

@media (max-width: 767px) {
    .copilot-page {
        padding-bottom: calc(7rem + env(safe-area-inset-bottom));
    }
}

@media (min-width: 768px) {
    .copilot-page {
        height: calc(100svh - 5rem);
        height: calc(100dvh - 5rem);
    }
}
</style>
