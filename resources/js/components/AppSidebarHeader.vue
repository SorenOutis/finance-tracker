<script setup lang="ts">
import { Moon, Sun } from 'lucide-vue-next';
import { ref, onMounted, onBeforeUnmount } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { resolvedAppearance, updateAppearance } = useAppearance();

const toggleTheme = (event: MouseEvent) => {
    const newTheme = resolvedAppearance.value === 'dark' ? 'light' : 'dark';

    if (!document.startViewTransition) {
        updateAppearance(newTheme);
        return;
    }

    const x = event.clientX;
    const y = event.clientY;
    const endRadius = Math.hypot(
        Math.max(x, innerWidth - x),
        Math.max(y, innerHeight - y),
    );

    const transition = document.startViewTransition(() => {
        updateAppearance(newTheme);
    });

    transition.ready.then(() => {
        const clipPath = [
            `circle(0px at ${x}px ${y}px)`,
            `circle(${endRadius}px at ${x}px ${y}px)`,
        ];

        document.documentElement.animate(
            {
                clipPath:
                    newTheme === 'dark' ? [...clipPath].reverse() : clipPath,
            },
            {
                duration: 500,
                easing: 'ease-in-out',
                pseudoElement:
                    newTheme === 'dark'
                        ? '::view-transition-old(root)'
                        : '::view-transition-new(root)',
            },
        );
    });
};

const currentTime = ref('');
const currentDate = ref('');
let timer: ReturnType<typeof setInterval>;

const updateTime = () => {
    const now = new Date();
    currentTime.value = now.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
    currentDate.value = now.toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

onMounted(() => {
    updateTime();
    timer = setInterval(updateTime, 1000);
});

onBeforeUnmount(() => {
    clearInterval(timer);
});
</script>

<template>
    <header
        class="flex h-14 shrink-0 items-center justify-between gap-2 border-sidebar-border/70 border-transparent px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:h-16 md:border-b md:px-6"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1 hidden md:inline-flex" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs
                    class="hidden md:flex"
                    :breadcrumbs="breadcrumbs"
                />
                <!-- Mobile native-like title -->
                <span
                    class="font-display -ml-1 text-[17px] font-semibold tracking-tight text-foreground md:hidden"
                    >{{ breadcrumbs[breadcrumbs.length - 1]?.title }}</span
                >
            </template>
        </div>

        <!-- Date/Time, Notifications & Theme Toggle -->
        <div class="flex items-center gap-1 sm:gap-3">
            <NotificationBell />

            <div class="hidden flex-col items-end justify-center sm:flex">
                <span
                    class="font-mono text-[10px] font-bold tracking-tight text-foreground sm:text-xs"
                    >{{ currentTime }}</span
                >
                <span
                    class="font-sans text-[8px] font-semibold tracking-wider text-muted-foreground uppercase sm:text-[10px]"
                    >{{ currentDate }}</span
                >
            </div>

            <button
                @click="toggleTheme"
                class="inline-flex items-center justify-center rounded-md p-1.5 text-sm font-medium transition-colors hover:bg-gray-100 sm:p-2 dark:hover:bg-neutral-800"
                :aria-label="`Switch to ${resolvedAppearance === 'dark' ? 'light' : 'dark'} mode`"
            >
                <Sun
                    v-if="resolvedAppearance === 'dark'"
                    class="h-4 w-4 sm:h-5 sm:w-5"
                />
                <Moon v-else class="h-4 w-4 sm:h-5 sm:w-5" />
            </button>
        </div>
    </header>
</template>
