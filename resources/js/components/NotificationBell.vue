<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Bell,
    BellRing,
    AlertTriangle,
    Target,
    TrendingUp,
    CheckCheck,
} from 'lucide-vue-next';
import { ref, onMounted, onUnmounted, computed } from 'vue';

interface Notification {
    id: string;
    type: string;
    title: string;
    message: string;
    severity: 'danger' | 'warning' | 'success' | 'info';
    action_url: string;
    created_at: string;
}

const showPanel = ref(false);
const notifications = ref<Notification[]>([]);
const unreadCount = ref(0);
const rootRef = ref<HTMLElement | null>(null);

const severityColors: Record<
    string,
    { bg: string; text: string; dot: string }
> = {
    danger: {
        bg: 'bg-destructive/10',
        text: 'text-destructive',
        dot: 'bg-destructive',
    },
    warning: {
        bg: 'bg-primary/10',
        text: 'text-primary',
        dot: 'bg-primary',
    },
    success: {
        bg: 'bg-primary/10',
        text: 'text-primary',
        dot: 'bg-primary',
    },
    info: { bg: 'bg-primary/10', text: 'text-primary', dot: 'bg-primary' },
};

const typeIcons: Record<string, any> = {
    bill_due: AlertTriangle,
    budget_alert: AlertTriangle,
    goal_complete: CheckCheck,
    goal_milestone: Target,
    insight: TrendingUp,
};

const fetchNotifications = async () => {
    try {
        const resp = await fetch('/notifications');
        const data = await resp.json();
        notifications.value = data.notifications || [];
        unreadCount.value = data.unread_count || 0;
    } catch {
        // Silent fail — notification bell shows 0
    }
};

const togglePanel = () => {
    showPanel.value = !showPanel.value;
    if (showPanel.value && !notifications.value.length) {
        fetchNotifications();
    }
};

const getTypeIcon = (type: string) => typeIcons[type] || BellRing;

const openNotification = (notification: Notification) => {
    if (!notification.action_url) {
        return;
    }
    showPanel.value = false;
    router.visit(notification.action_url);
};

const onDocumentClick = (event: MouseEvent) => {
    if (
        showPanel.value &&
        rootRef.value &&
        !rootRef.value.contains(event.target as Node)
    ) {
        showPanel.value = false;
    }
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        showPanel.value = false;
    }
};

const uniqueTypes = computed(() => {
    const types = new Set(notifications.value.map((n) => n.type));
    return Array.from(types);
});

let pollTimer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    fetchNotifications();
    // Poll every 5 minutes
    pollTimer = setInterval(fetchNotifications, 5 * 60 * 1000);
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <div ref="rootRef" class="relative">
        <button
            type="button"
            @click.stop="togglePanel"
            class="relative flex size-9 cursor-pointer items-center justify-center rounded-lg border border-border/40 bg-card transition-colors hover:bg-accent/30"
            aria-label="Notifications"
            aria-haspopup="true"
            :aria-expanded="showPanel"
        >
            <Bell class="h-4 w-4 text-muted-foreground" />
            <span
                v-if="unreadCount > 0"
                class="absolute -top-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-destructive text-[7px] font-bold text-white ring-2 ring-card"
                >{{ unreadCount > 9 ? '9+' : unreadCount }}</span
            >
        </button>

        <Transition
            :duration="150"
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95 translate-y-2"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0 scale-95 translate-y-2"
        >
            <div
                v-if="showPanel"
                class="absolute top-full right-0 z-50 mt-2 w-[min(360px,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-border/40 bg-card shadow-2xl"
            >
                <div
                    class="flex items-center justify-between border-b border-border/20 px-4 py-3"
                >
                    <div class="flex items-center gap-2">
                        <BellRing class="h-4 w-4 text-primary" />
                        <span class="text-sm font-bold">Notifications</span>
                        <span
                            v-if="unreadCount"
                            class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[9px] font-bold text-primary"
                            >{{ unreadCount }}</span
                        >
                    </div>
                    <button
                        type="button"
                        @click="fetchNotifications"
                        class="text-[10px] font-semibold text-primary hover:underline"
                    >
                        Refresh
                    </button>
                </div>

                <div
                    v-if="notifications.length"
                    class="max-h-90 overflow-y-auto"
                >
                    <button
                        v-for="n in notifications"
                        :key="n.id"
                        type="button"
                        class="flex w-full cursor-pointer items-start gap-3 border-b border-border/10 px-4 py-3 text-left transition-colors last:border-0 hover:bg-accent/20 focus-visible:bg-accent/20"
                        @click="openNotification(n)"
                    >
                        <div
                            :class="[
                                'shrink-0 rounded-lg p-1.5',
                                severityColors[n.severity]?.bg || 'bg-muted/30',
                            ]"
                        >
                            <component
                                :is="getTypeIcon(n.type)"
                                :class="[
                                    'h-3.5 w-3.5',
                                    severityColors[n.severity]?.text ||
                                        'text-muted-foreground',
                                ]"
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[11px] font-semibold text-foreground"
                            >
                                {{ n.title }}
                            </p>
                            <p class="mt-0.5 text-[10px] text-muted-foreground">
                                {{ n.message }}
                            </p>
                        </div>
                        <div
                            class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                            :class="
                                severityColors[n.severity]?.dot ||
                                'bg-muted-foreground'
                            "
                        ></div>
                    </button>
                </div>
                <div v-else class="px-4 py-8 text-center">
                    <Bell
                        class="mx-auto mb-2 h-8 w-8 text-muted-foreground/20"
                    />
                    <p class="text-[11px] text-muted-foreground">
                        No new notifications
                    </p>
                </div>

                <div
                    v-if="notifications.length"
                    class="border-t border-border/20 bg-muted/20 px-4 py-2.5"
                >
                    <p class="text-center text-[9px] text-muted-foreground">
                        {{ uniqueTypes.length }} notification type{{
                            uniqueTypes.length !== 1 ? 's' : ''
                        }}
                    </p>
                </div>
            </div>
        </Transition>
    </div>
</template>
