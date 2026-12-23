<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Plus,
    Wallet,
    CalendarClock,
    ArrowDownRight,
    ArrowUpRight,
} from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const open = ref(false);
const rootRef = ref<HTMLElement | null>(null);

interface QuickAddOption {
    key: string;
    href: string;
    label: string;
    sub: string;
    icon: LucideIcon;
}

const quickAddOptions: QuickAddOption[] = [
    {
        key: 'wallets-add-modal',
        href: '/wallets',
        label: 'Wallet',
        sub: 'Account or card',
        icon: Wallet,
    },
    {
        key: 'expenses-add-modal',
        href: '/expenses',
        label: 'Expense',
        sub: 'One-time spend',
        icon: ArrowUpRight,
    },
    {
        key: 'bills-add-modal',
        href: '/bills',
        label: 'Bill',
        sub: 'Recurring expense',
        icon: CalendarClock,
    },
    {
        key: 'incomes-add-modal',
        href: '/incomes',
        label: 'Income',
        sub: 'Recurring earning',
        icon: ArrowDownRight,
    },
];

const radialRadius = 140;
const radialAngles = [90, 120, 150, 180];

const radialItems = quickAddOptions.map((item, index) => {
    const radians = (radialAngles[index] * Math.PI) / 180;

    return {
        ...item,
        x: Math.round(radialRadius * Math.cos(radians)),
        y: -Math.round(radialRadius * Math.sin(radians)),
        labelAbove: radialAngles[index] === 90,
    };
});

const triggerAdd = (option: QuickAddOption) => {
    open.value = false;
    try {
        localStorage.setItem(option.key, 'true');
    } catch {
        /* ignore */
    }
    router.visit(option.href);
};

const toggle = () => {
    open.value = !open.value;
};
const close = () => {
    open.value = false;
};

const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') close();
};
const onPointerDown = (e: MouseEvent) => {
    if (!open.value) return;
    const target = e.target as Node;
    if (rootRef.value && !rootRef.value.contains(target)) close();
};

onMounted(() => {
    window.addEventListener('keydown', onKey);
    document.addEventListener('mousedown', onPointerDown);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('mousedown', onPointerDown);
});
</script>

<template>
    <div class="hidden md:block">
        <!-- Soft backdrop dim -->
        <Transition
            enter-active-class="transition-opacity duration-200"
            leave-active-class="transition-opacity duration-200"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                @click="close"
                aria-hidden="true"
                class="fixed inset-0 z-[55] bg-background/50 backdrop-blur-[2px]"
            />
        </Transition>

        <!-- Fixed 56x56 anchor at the corner -->
        <div
            ref="rootRef"
            :data-open="open"
            class="fixed right-6 bottom-6 z-[60] h-14 w-14"
        >
            <!-- Radial add actions -->
            <button
                v-for="(item, index) in radialItems"
                :key="item.key"
                type="button"
                :aria-label="`Add ${item.label}`"
                :title="item.sub"
                :tabindex="open ? 0 : -1"
                class="absolute top-1/2 left-1/2 flex h-11 w-11 items-center justify-center rounded-full border shadow-lg transition-all duration-300 ease-out"
                :class="[
                    open ? 'pointer-events-auto' : 'pointer-events-none',
                    'border-border/40 bg-card text-foreground hover:border-primary/40 hover:bg-primary/10 hover:text-primary',
                ]"
                :style="{
                    transform: open
                        ? `translate(calc(-50% + ${item.x}px), calc(-50% + ${item.y}px))`
                        : 'translate(-50%, -50%) scale(0.2)',
                    opacity: open ? 1 : 0,
                    transitionDelay: `${
                        open
                            ? index * 40
                            : (radialItems.length - 1 - index) * 25
                    }ms`,
                }"
                @click="triggerAdd(item)"
            >
                <component :is="item.icon" class="h-5 w-5" />
                <span
                    class="pointer-events-none absolute rounded-full border border-border/40 bg-card px-2 py-0.5 text-[10px] font-semibold whitespace-nowrap text-foreground shadow-sm"
                    :class="
                        item.labelAbove
                            ? 'bottom-full mb-1.5'
                            : 'top-full mt-1.5'
                    "
                    >{{ item.label }}</span
                >
            </button>

            <!-- The FAB itself -->
            <button
                type="button"
                @click="toggle"
                :aria-expanded="open"
                aria-label="Quick add"
                class="absolute inset-0 flex items-center justify-center rounded-full bg-primary text-primary-foreground shadow-lg ring-4 ring-background transition-transform outline-none active:scale-95"
            >
                <Plus
                    class="h-5 w-5 transition-transform duration-300"
                    :class="open ? 'rotate-[135deg]' : ''"
                />
            </button>
        </div>
    </div>
</template>
