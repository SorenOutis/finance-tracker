<script setup lang="ts">
import {
    CheckCheck,
    AlertTriangle,
    Info,
    X,
    AlertCircle,
} from 'lucide-vue-next';
import { useToast } from '@/composables/useToast';

const { toasts, removeToast } = useToast();

const progressColors: Record<string, string> = {
    success: 'bg-primary/30',
    warning: 'bg-primary/30',
    info: 'bg-primary/30',
    error: 'bg-destructive/30',
};

const typeConfig: Record<
    string,
    {
        icon: any;
        bg: string;
        border: string;
        iconBg: string;
        iconColor: string;
        titleColor: string;
        msgColor: string;
    }
> = {
    success: {
        icon: CheckCheck,
        bg: 'bg-primary/10',
        border: 'border-primary/20',
        iconBg: 'bg-primary/20',
        iconColor: 'text-primary',
        titleColor: 'text-primary',
        msgColor: 'text-primary/70',
    },
    warning: {
        icon: AlertTriangle,
        bg: 'bg-primary/10',
        border: 'border-primary/20',
        iconBg: 'bg-primary/20',
        iconColor: 'text-primary',
        titleColor: 'text-primary',
        msgColor: 'text-primary/70',
    },
    info: {
        icon: Info,
        bg: 'bg-primary/10',
        border: 'border-primary/20',
        iconBg: 'bg-primary/20',
        iconColor: 'text-primary',
        titleColor: 'text-primary',
        msgColor: 'text-primary/70',
    },
    error: {
        icon: AlertCircle,
        bg: 'bg-destructive/10',
        border: 'border-destructive/20',
        iconBg: 'bg-destructive/20',
        iconColor: 'text-destructive',
        titleColor: 'text-destructive',
        msgColor: 'text-destructive/70',
    },
};
</script>

<template>
    <Teleport to="body">
        <div
            class="pointer-events-none fixed top-16 right-4 z-[9999] flex flex-col gap-2 sm:top-20 sm:flex-col-reverse"
            role="status"
            aria-live="polite"
        >
            <TransitionGroup
                enter-active-class="transition duration-[400ms] ease-out"
                enter-from-class="opacity-0 translate-x-8 -translate-y-2 scale-90"
                leave-active-class="transition duration-200 ease-in"
                leave-to-class="opacity-0 translate-x-full scale-90"
                move-class="transition duration-300 ease-out"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    :class="[
                        'pointer-events-auto relative flex w-full max-w-90 items-center gap-2.5 rounded-xl border p-3 pb-4 shadow-lg',
                        typeConfig[toast.type]?.bg || 'bg-muted/20',
                        typeConfig[toast.type]?.border || 'border-border/30',
                    ]"
                >
                    <div
                        :class="[
                            'shrink-0 rounded-lg p-1',
                            typeConfig[toast.type]?.iconBg || 'bg-muted/30',
                            typeConfig[toast.type]?.iconColor ||
                                'text-muted-foreground',
                        ]"
                    >
                        <component
                            :is="typeConfig[toast.type]?.icon || Info"
                            class="h-3.5 w-3.5"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p
                            :class="[
                                'text-[10px] font-bold',
                                typeConfig[toast.type]?.titleColor ||
                                    'text-foreground',
                            ]"
                        >
                            {{ toast.title }}
                        </p>
                        <p
                            v-if="toast.message"
                            :class="[
                                'text-[9px] leading-tight font-medium',
                                typeConfig[toast.type]?.msgColor ||
                                    'text-muted-foreground',
                            ]"
                        >
                            {{ toast.message }}
                        </p>
                    </div>
                    <button
                        @click="removeToast(toast.id)"
                        aria-label="Dismiss notification"
                        class="flex size-8 shrink-0 items-center justify-center rounded-md transition-colors hover:bg-black/5 dark:hover:bg-white/10"
                    >
                        <X class="h-3 w-3 text-muted-foreground/60" />
                    </button>
                    <!-- Progress bar -->
                    <div
                        class="absolute right-0 bottom-0 left-0 h-0.5 overflow-hidden rounded-b-xl bg-black/[0.04] dark:bg-white/[0.04]"
                    >
                        <div
                            class="toast-progress h-full rounded-b-xl"
                            :class="
                                progressColors[toast.type] ||
                                'bg-muted-foreground/20'
                            "
                            :style="{
                                animationDuration:
                                    (toast.duration ?? 3000) + 'ms',
                            }"
                        ></div>
                    </div>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<style scoped>
@keyframes toast-progress {
    from {
        width: 100%;
    }
    to {
        width: 0%;
    }
}

.toast-progress {
    animation: toast-progress linear forwards;
}
</style>
