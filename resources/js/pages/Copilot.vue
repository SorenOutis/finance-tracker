<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Bot,
    CheckCircle2,
    Copy,
    Lightbulb,
    MessageSquarePlus,
    Send,
    Sparkles,
    Trash2,
    User,
    WifiOff,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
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

const draft = ref('');
const processing = ref(false);
const messagesEnd = ref<HTMLElement | null>(null);
const messagesContainer = ref<HTMLElement | null>(null);
const composerInput = ref<HTMLTextAreaElement | null>(null);
const messages = computed(() => props.activeConversation?.messages ?? []);

// Typewriter reveal for freshly received assistant answers.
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

const scrollMessagesToBottom = () => {
    if (messagesContainer.value) {
        messagesContainer.value.scrollTop =
            messagesContainer.value.scrollHeight;
    }
};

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
        scrollMessagesToBottom();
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
        if (!pendingTyping.value) return;
        pendingTyping.value = false;
        const last = props.activeConversation?.messages.at(-1);
        if (last?.role === 'assistant') startTyping(last);
    },
);

onBeforeUnmount(stopTyping);

const scrollToBottom = async () => {
    await nextTick();
    messagesEnd.value?.scrollIntoView({ behavior: 'smooth', block: 'end' });
};

watch(
    () => [
        props.activeConversation?.id,
        props.activeConversation?.messages.length,
    ],
    () => {
        scrollToBottom();
    },
    { immediate: true },
);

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

    stopTyping();
    pendingTyping.value = true;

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
                });
            },
            onError: () => {
                pendingTyping.value = false;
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

const conversationToDelete = ref<ConversationSummary | null>(null);

const deleteConversation = (conversation: ConversationSummary) => {
    conversationToDelete.value = conversation;
};

const onDeleteDialogOpenChange = (open: boolean) => {
    if (!open) conversationToDelete.value = null;
};

const confirmDelete = () => {
    const target = conversationToDelete.value;
    if (!target) return;
    conversationToDelete.value = null;
    router.delete(`/copilot/conversations/${target.id}`, {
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
            <!-- Hero -->
            <div
                class="animate-fade-up stagger-1 relative shrink-0 overflow-hidden rounded-3xl border border-border/50 bg-card p-3 sm:p-5"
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
                class="grid min-h-0 flex-1 grid-rows-[auto_minmax(0,1fr)] gap-3 sm:gap-4 md:gap-6 lg:grid-cols-[260px_1fr] lg:grid-rows-1"
            >
                <!-- Conversations -->
                <aside
                    class="surface-card animate-fade-up stagger-2 flex min-h-0 shrink-0 flex-col overflow-hidden p-2.5 sm:p-4 lg:max-h-none lg:shrink"
                >
                    <p
                        class="mb-1.5 hidden shrink-0 px-1 font-sans text-[10px] font-bold text-muted-foreground sm:mb-2 sm:block"
                    >
                        Conversations
                    </p>
                    <div
                        v-if="conversations.length"
                        class="scrollbar-hide flex max-h-[4.5rem] min-h-0 gap-2 overflow-x-auto pb-1 sm:max-h-28 lg:max-h-none lg:flex-1 lg:flex-col lg:overflow-x-hidden lg:overflow-y-auto lg:pb-0"
                    >
                        <div
                            v-for="conversation in conversations"
                            :key="conversation.id"
                            class="group flex w-44 shrink-0 items-center gap-1 rounded-xl border transition-colors sm:w-48 lg:w-full"
                            :class="
                                activeConversation?.id === conversation.id
                                    ? 'border-primary/30 bg-primary/10 text-primary'
                                    : 'border-transparent text-foreground hover:bg-muted/50'
                            "
                        >
                            <button
                                type="button"
                                class="min-w-0 flex-1 px-2.5 py-1.5 text-left sm:py-2"
                                @click="openConversation(conversation.id)"
                            >
                                <span
                                    class="block truncate text-[11px] font-semibold"
                                    >{{
                                        conversation.title || 'New conversation'
                                    }}</span
                                >
                                <span
                                    class="block truncate text-[9px] text-muted-foreground"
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
                    <p v-else class="px-1 text-[11px] text-muted-foreground">
                        No conversations yet. Ask your first question to start.
                    </p>

                    <div
                        class="mt-3 hidden shrink-0 rounded-xl border border-border/40 bg-muted/20 p-3 lg:block"
                    >
                        <p class="text-[9px] font-bold text-muted-foreground">
                            This month
                        </p>
                        <div class="mt-1.5 space-y-1">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-muted-foreground"
                                    >Balance</span
                                >
                                <span class="font-mono font-bold">{{
                                    formatCurrency(overview.balance)
                                }}</span>
                            </div>
                            <div class="flex justify-between text-[10px]">
                                <span class="text-muted-foreground">Net</span>
                                <span
                                    class="font-mono font-bold"
                                    :class="
                                        overview.month_net >= 0
                                            ? 'text-fin-gain'
                                            : 'text-fin-loss'
                                    "
                                    >{{
                                        formatCurrency(overview.month_net)
                                    }}</span
                                >
                            </div>
                        </div>
                        <p
                            v-if="aiStatus"
                            class="mt-2 border-t border-border/40 pt-2 text-[9px] text-muted-foreground"
                        >
                            AI messages today:
                            {{ aiStatus.daily_used }} /
                            {{ aiStatus.daily_message_limit }}
                        </p>
                    </div>
                </aside>

                <!-- Chat -->
                <section
                    class="surface-card animate-fade-up stagger-3 flex min-h-0 flex-col overflow-hidden"
                >
                    <div
                        class="flex shrink-0 items-center justify-between gap-2 border-b border-border/40 px-4 py-3"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="flex h-8 w-8 items-center justify-center rounded-xl bg-primary/10 text-primary"
                            >
                                <Bot class="h-4 w-4" />
                            </span>
                            <div>
                                <p class="text-xs font-bold text-foreground">
                                    Financial Copilot
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        ref="messagesContainer"
                        class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain px-3 py-4 sm:px-4"
                        aria-live="polite"
                    >
                        <!-- Empty state -->
                        <div
                            v-if="!messages.length && !processing"
                            class="flex flex-col items-center justify-center px-4 py-8 text-center"
                        >
                            <span
                                class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-primary/10 text-primary"
                            >
                                <Sparkles class="h-5 w-5" />
                            </span>
                            <h2 class="text-sm font-bold text-foreground">
                                Ask about your money
                            </h2>
                            <p
                                class="mt-1 max-w-sm text-[11px] text-muted-foreground"
                            >
                                Spending, savings, bills, forecasts, or what-if
                                scenarios.
                            </p>
                            <div
                                class="mt-4 flex flex-wrap justify-center gap-2"
                            >
                                <button
                                    v-for="question in suggestedQuestions.slice(
                                        0,
                                        4,
                                    )"
                                    :key="question"
                                    type="button"
                                    class="rounded-full border border-border/60 bg-card px-3 py-1.5 text-[10px] font-semibold text-foreground transition-colors hover:border-primary/40 hover:text-primary"
                                    @click="send(question)"
                                >
                                    {{ question }}
                                </button>
                            </div>
                        </div>

                        <template v-for="message in messages" :key="message.id">
                            <!-- User message -->
                            <div
                                v-if="message.role === 'user'"
                                class="animate-message-in flex justify-end gap-2"
                            >
                                <div
                                    class="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-3.5 py-2.5 text-xs leading-relaxed font-medium text-primary-foreground shadow-sm"
                                >
                                    {{ message.content }}
                                </div>
                                <span
                                    class="mt-0.5 hidden h-7 w-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground sm:flex"
                                >
                                    <User class="h-3.5 w-3.5" />
                                </span>
                            </div>

                            <!-- Assistant message -->
                            <div v-else class="animate-message-in flex gap-2">
                                <span
                                    class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                                >
                                    <Bot class="h-3.5 w-3.5" />
                                </span>
                                <div
                                    class="max-w-[92%] min-w-0 flex-1 rounded-2xl rounded-bl-md border border-border/50 bg-muted/25 px-3.5 py-3 sm:max-w-[85%]"
                                >
                                    <p
                                        class="text-xs leading-relaxed font-bold text-foreground"
                                    >
                                        {{
                                            isTyping(message)
                                                ? typedText
                                                : message.metadata?.answer ||
                                                  message.content
                                        }}<span
                                            v-if="isTyping(message)"
                                            class="typing-caret"
                                            aria-hidden="true"
                                        ></span>
                                    </p>

                                    <template v-if="!isTyping(message)">
                                        <p
                                            v-if="message.metadata?.explanation"
                                            class="mt-1.5 text-[11px] leading-relaxed text-muted-foreground"
                                        >
                                            {{ message.metadata.explanation }}
                                        </p>

                                        <!-- Provider / limit notice -->
                                        <p
                                            v-if="message.metadata?.notice"
                                            class="mt-2 flex items-start gap-1.5 rounded-lg border border-primary/20 bg-primary/[0.04] px-2.5 py-1.5 text-[9px] leading-snug font-semibold text-foreground"
                                        >
                                            <AlertTriangle
                                                class="mt-0.5 h-3 w-3 shrink-0 text-primary"
                                            />
                                            {{ message.metadata.notice }}
                                        </p>

                                        <!-- Figures -->
                                        <div
                                            v-if="
                                                message.metadata?.figures
                                                    ?.length
                                            "
                                            class="mt-2.5 grid grid-cols-2 gap-1.5 sm:grid-cols-3"
                                        >
                                            <div
                                                v-for="figure in message
                                                    .metadata.figures"
                                                :key="figure.label"
                                                class="rounded-xl border border-border/40 bg-card px-2.5 py-1.5"
                                            >
                                                <p
                                                    class="text-[8px] leading-tight font-semibold text-muted-foreground"
                                                >
                                                    {{ figure.label }}
                                                </p>
                                                <p
                                                    class="font-mono text-[11px] leading-tight font-bold break-words text-foreground"
                                                >
                                                    {{ figure.value }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Risks -->
                                        <div
                                            v-if="
                                                message.metadata?.risks?.length
                                            "
                                            class="mt-2 space-y-1"
                                        >
                                            <p
                                                v-for="risk in message.metadata
                                                    .risks"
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
                                                message.metadata?.actions
                                                    ?.length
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
                                        <div
                                            v-if="
                                                message.metadata?.assumptions
                                                    ?.length
                                            "
                                            class="mt-2 space-y-1"
                                        >
                                            <p
                                                class="text-[8px] font-bold text-muted-foreground"
                                            >
                                                Assumptions
                                            </p>
                                            <p
                                                v-for="assumption in message
                                                    .metadata.assumptions"
                                                :key="assumption"
                                                class="flex items-start gap-1.5 text-[10px] leading-snug text-muted-foreground"
                                            >
                                                <span
                                                    class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-muted-foreground"
                                                ></span>
                                                {{ assumption }}
                                            </p>
                                        </div>

                                        <!-- Supporting records -->
                                        <details
                                            v-if="
                                                message.metadata
                                                    ?.supporting_records?.length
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
                                                    ) in message.metadata
                                                        .supporting_records"
                                                    :key="index"
                                                    class="font-mono break-words"
                                                >
                                                    {{ JSON.stringify(record) }}
                                                </p>
                                            </div>
                                        </details>

                                        <div
                                            class="mt-2.5 flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                class="inline-flex items-center gap-1 rounded-full bg-card px-2 py-0.5 text-[8px] font-bold text-muted-foreground ring-1 ring-border/50"
                                            >
                                                <Sparkles class="h-2.5 w-2.5" />
                                                {{
                                                    message.metadata?.source ===
                                                    'ai'
                                                        ? 'AI + verified data'
                                                        : 'Verified calculations'
                                                }}
                                            </span>
                                            <button
                                                type="button"
                                                class="ml-auto inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[8px] font-bold text-muted-foreground transition-colors hover:text-primary"
                                                @click="copyMessage(message)"
                                            >
                                                <Copy class="h-2.5 w-2.5" />
                                                Copy
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- Typing indicator -->
                        <div
                            v-if="processing"
                            class="animate-message-in flex items-center gap-2"
                            role="status"
                            aria-label="Copilot is thinking"
                        >
                            <span
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                            >
                                <Bot class="h-3.5 w-3.5" />
                            </span>
                            <div
                                class="flex items-center gap-1 rounded-2xl rounded-bl-md border border-border/50 bg-muted/25 px-3.5 py-3"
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

                        <div ref="messagesEnd"></div>
                    </div>

                    <!-- Composer -->
                    <div
                        class="shrink-0 border-t border-border/40 bg-card px-3 py-3 sm:px-4"
                    >
                        <div
                            v-if="
                                messages.length &&
                                !processing &&
                                suggestedQuestions.length
                            "
                            class="scrollbar-hide mb-2 flex gap-1.5 overflow-x-auto pb-1"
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
                            class="flex items-end gap-2"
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
                                placeholder="Ask about spending, savings, budgets, or what-if scenarios…"
                                class="max-h-28 min-h-10 flex-1 resize-none rounded-xl border border-border/70 bg-background px-3 py-2.5 text-xs text-foreground placeholder:text-muted-foreground/70 focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                                @input="resizeComposer"
                                @keydown="handleKeydown"
                            ></textarea>
                            <button
                                type="submit"
                                :disabled="processing || !draft.trim()"
                                aria-label="Send message"
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Send class="h-4 w-4" />
                            </button>
                        </form>
                        <p
                            class="mt-1.5 text-[9px] leading-snug text-muted-foreground"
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

        <!-- Delete conversation confirmation (Apple HIG-style alert) -->
        <Dialog
            v-if="conversationToDelete"
            :open="true"
            @update:open="onDeleteDialogOpenChange"
        >
            <DialogContent
                :show-close-button="false"
                class="max-w-[300px] gap-0 overflow-hidden rounded-2xl border-border/60 bg-card p-0 text-center shadow-2xl"
            >
                <div class="px-4 pt-4 pb-3.5">
                    <DialogTitle
                        class="text-[15px] leading-snug font-semibold text-foreground"
                    >
                        Delete conversation?
                    </DialogTitle>
                    <DialogDescription
                        class="mt-1 text-[12px] leading-snug text-muted-foreground"
                    >
                        “{{
                            conversationToDelete?.title || 'New conversation'
                        }}” will be permanently deleted.
                    </DialogDescription>
                </div>
                <div class="grid grid-cols-2 border-t border-border/60">
                    <button
                        type="button"
                        class="border-r border-border/60 py-2.5 text-[13px] font-medium text-foreground transition-colors hover:bg-muted/60 active:bg-muted"
                        @click="conversationToDelete = null"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="py-2.5 text-[13px] font-semibold text-destructive transition-colors hover:bg-destructive/10 active:bg-destructive/15"
                        @click="confirmDelete"
                    >
                        Delete
                    </button>
                </div>
            </DialogContent>
        </Dialog>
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
