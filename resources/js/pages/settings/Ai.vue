<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Bot,
    CheckCircle2,
    KeyRound,
    Server,
    ShieldCheck,
    Trash2,
    WifiOff,
} from 'lucide-vue-next';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface AiStatus {
    configured: boolean;
    source: 'env' | 'user' | 'none' | string;
    model: string;
    endpoint_host: string | null;
    timeout: number;
    max_tokens: number;
    temperature: number;
    daily_message_limit: number;
    daily_used: number;
    daily_remaining: number;
    is_enabled: boolean;
}

interface Props {
    status: AiStatus;
    hasUserKey: boolean;
    values: {
        api_endpoint: string;
        model: string;
        timeout: number | null;
        max_tokens: number | null;
        temperature: number | null;
        daily_message_limit: number | null;
        is_enabled: boolean;
    };
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings' },
    { title: 'AI Provider', href: '/settings/ai' },
];
const { addToast } = useToast();
const { confirm } = useConfirm();

const form = useForm({
    api_endpoint: props.values.api_endpoint ?? '',
    api_key: '',
    model: props.values.model ?? '',
    timeout: props.values.timeout ?? '',
    max_tokens: props.values.max_tokens ?? '',
    temperature: props.values.temperature ?? '',
    daily_message_limit: props.values.daily_message_limit ?? '',
    is_enabled: props.values.is_enabled,
});

const save = () => {
    form.patch('/settings/ai', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            form.api_key = '';
            addToast({
                type: 'success',
                title: 'AI provider settings saved',
                message: 'The update is applied to new copilot questions.',
            });
        },
    });
};

const removeKey = async () => {
    const confirmed = await confirm({
        title: 'Remove the saved API key for this account?',
        confirmLabel: 'Remove',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete('/settings/ai/key', {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'API key removed',
                message:
                    'The copilot will use local calculations unless a server key exists.',
            });
        },
    });
};

const sourceLabel = () => {
    if (props.status.source === 'user') return 'Your saved provider settings';
    if (props.status.source === 'env')
        return 'Server environment configuration';
    return 'No provider key configured';
};
</script>

<template>
    <Head title="AI provider settings" />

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
                        <Bot class="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <h1
                            class="font-display text-2xl font-semibold text-foreground sm:text-3xl"
                        >
                            AI Provider
                        </h1>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Connect any OpenAI-compatible provider for the
                            Financial Copilot
                        </p>
                    </div>
                </div>
            </div>

            <!-- Status -->
            <section
                class="surface-card max-w-2xl rounded-2xl p-4 sm:rounded-[20px] sm:p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl"
                            :class="
                                status.configured
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-muted/50 text-muted-foreground'
                            "
                        >
                            <component
                                :is="status.configured ? CheckCircle2 : WifiOff"
                                class="h-4 w-4"
                            />
                        </span>
                        <div>
                            <p class="text-sm font-bold text-foreground">
                                {{
                                    status.configured
                                        ? 'Provider connected'
                                        : 'Offline calculations mode'
                                }}
                            </p>
                            <p class="text-[10px] text-muted-foreground">
                                {{ sourceLabel() }}
                            </p>
                        </div>
                    </div>
                    <span
                        class="inline-flex items-center gap-1 rounded-full border border-border/50 px-2.5 py-1 text-[10px] font-bold text-muted-foreground"
                    >
                        <Server class="h-3 w-3" />
                        {{ status.endpoint_host || 'No endpoint' }}
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">Model</p>
                        <p
                            class="mt-0.5 truncate text-[11px] font-bold text-foreground"
                        >
                            {{ status.model }}
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">
                            Daily usage
                        </p>
                        <p
                            class="mt-0.5 font-mono text-[11px] font-bold text-foreground"
                        >
                            {{ status.daily_used }} /
                            {{ status.daily_message_limit }}
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">Timeout</p>
                        <p
                            class="mt-0.5 font-mono text-[11px] font-bold text-foreground"
                        >
                            {{ status.timeout }}s
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-border/40 bg-muted/20 p-2.5"
                    >
                        <p class="text-[9px] text-muted-foreground">
                            Temperature
                        </p>
                        <p
                            class="mt-0.5 font-mono text-[11px] font-bold text-foreground"
                        >
                            {{ status.temperature }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Form -->
            <form
                class="surface-card max-w-2xl space-y-4 p-4 sm:rounded-[20px] sm:p-6"
                @submit.prevent="save"
            >
                <div class="flex items-center gap-2">
                    <KeyRound class="h-4 w-4 text-muted-foreground" />
                    <h2 class="font-display text-sm font-bold text-foreground">
                        Provider configuration
                    </h2>
                </div>

                <div>
                    <label
                        for="ai-endpoint"
                        class="block text-[11px] font-bold text-foreground"
                    >
                        API endpoint
                    </label>
                    <input
                        id="ai-endpoint"
                        v-model="form.api_endpoint"
                        type="url"
                        placeholder="https://api.openai.com/v1"
                        class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.api_endpoint"
                        class="mt-1 text-[10px] text-fin-loss"
                    >
                        {{ form.errors.api_endpoint }}
                    </p>
                    <p class="mt-1 text-[9px] text-muted-foreground">
                        Leave blank to use the server default. Only public HTTPS
                        URLs are allowed; localhost, private addresses, and
                        internal host names are rejected. The app appends
                        /chat/completions when needed.
                    </p>
                </div>

                <div>
                    <label
                        for="ai-key"
                        class="block text-[11px] font-bold text-foreground"
                    >
                        API key
                    </label>
                    <input
                        id="ai-key"
                        v-model="form.api_key"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="
                            hasUserKey
                                ? 'Saved key is hidden. Leave blank to keep it.'
                                : 'Paste your API key'
                        "
                        class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.api_key"
                        class="mt-1 text-[10px] text-fin-loss"
                    >
                        {{ form.errors.api_key }}
                    </p>
                    <div
                        class="mt-1.5 flex items-start gap-1.5 text-[9px] leading-relaxed text-muted-foreground"
                    >
                        <ShieldCheck
                            class="mt-0.5 h-3 w-3 shrink-0 text-primary"
                        />
                        Keys are stored encrypted on the server and never shown
                        in page data, browser storage, or logs.
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label
                            for="ai-model"
                            class="block text-[11px] font-bold text-foreground"
                        >
                            Model
                        </label>
                        <input
                            id="ai-model"
                            v-model="form.model"
                            type="text"
                            placeholder="gpt-4o-mini"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.model"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ form.errors.model }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="ai-timeout"
                            class="block text-[11px] font-bold text-foreground"
                        >
                            Timeout (seconds)
                        </label>
                        <input
                            id="ai-timeout"
                            v-model="form.timeout"
                            type="number"
                            min="1"
                            max="120"
                            placeholder="20"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.timeout"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ form.errors.timeout }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="ai-max-tokens"
                            class="block text-[11px] font-bold text-foreground"
                        >
                            Max tokens
                        </label>
                        <input
                            id="ai-max-tokens"
                            v-model="form.max_tokens"
                            type="number"
                            min="64"
                            max="4000"
                            placeholder="900"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.max_tokens"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ form.errors.max_tokens }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="ai-temperature"
                            class="block text-[11px] font-bold text-foreground"
                        >
                            Temperature (0 – 2)
                        </label>
                        <input
                            id="ai-temperature"
                            v-model="form.temperature"
                            type="number"
                            min="0"
                            max="2"
                            step="0.1"
                            placeholder="0.2"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.temperature"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ form.errors.temperature }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="ai-daily-limit"
                            class="block text-[11px] font-bold text-foreground"
                        >
                            Daily message limit
                        </label>
                        <input
                            id="ai-daily-limit"
                            v-model="form.daily_message_limit"
                            type="number"
                            min="1"
                            max="1000"
                            placeholder="100"
                            class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.daily_message_limit"
                            class="mt-1 text-[10px] text-fin-loss"
                        >
                            {{ form.errors.daily_message_limit }}
                        </p>
                    </div>
                    <label
                        for="ai-enabled"
                        class="flex cursor-pointer items-center gap-2 self-end rounded-xl border border-border/40 bg-muted/20 px-3 py-2.5"
                    >
                        <input
                            id="ai-enabled"
                            v-model="form.is_enabled"
                            type="checkbox"
                            class="h-3.5 w-3.5 rounded border-border accent-primary"
                        />
                        <span class="text-[11px] font-semibold text-foreground">
                            Enable AI provider
                        </span>
                    </label>
                </div>

                <p
                    class="flex items-start gap-1.5 rounded-xl border border-border/40 bg-muted/20 p-2.5 text-[10px] leading-relaxed text-muted-foreground"
                >
                    <AlertTriangle
                        class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary"
                    />
                    If the provider is disabled, unreachable, or over the daily
                    limit, the Copilot uses verified local calculations and says
                    so clearly. It never fakes an AI response.
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-50"
                    >
                        <CheckCircle2 class="h-3.5 w-3.5" />
                        Save AI settings
                    </button>
                    <button
                        v-if="hasUserKey"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-destructive/40 bg-destructive/5 px-3.5 py-2 text-xs font-semibold text-destructive transition-colors hover:bg-destructive/10"
                        @click="removeKey"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        Remove saved key
                    </button>
                    <Link
                        href="/copilot"
                        class="text-[10px] font-bold text-primary hover:underline"
                        >Open Copilot →</Link
                    >
                </div>
            </form>
        </div>
    </AppLayout>
</template>
