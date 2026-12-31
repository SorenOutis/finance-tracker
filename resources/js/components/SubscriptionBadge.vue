<script setup lang="ts">
import { computed } from 'vue';

interface Props {
    tier: 'pro' | 'enterprise';
    isTrial?: boolean;
    size?: 'sm' | 'md' | 'hero';
    label?: string;
}

const props = withDefaults(defineProps<Props>(), {
    isTrial: false,
    size: 'md',
    label: undefined,
});

const displayLabel = computed(() => {
    if (props.label) {
        return props.label;
    }

    const base = props.tier === 'enterprise' ? 'Enterprise' : 'Pro';

    if (props.isTrial && props.size !== 'sm') {
        return `${base} Trial`;
    }

    return base;
});

const surfaceClasses = computed(() =>
    props.tier === 'enterprise'
        ? 'border-white/20 bg-gradient-to-b from-[#2a2f3a] to-[#14171e] text-[#eef2f7] shadow-[inset_0_1px_0_rgba(255,255,255,0.18),0_1px_2px_rgba(0,0,0,0.3)]'
        : 'border-white/25 bg-gradient-to-b from-[#242427] to-[#0f0f11] text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.18),0_1px_2px_rgba(0,0,0,0.3)]',
);

const sizeClasses = computed(() => {
    if (props.size === 'hero') {
        return 'gap-1.5 px-3 py-1 text-xs font-medium tracking-[0.01em]';
    }

    if (props.size === 'sm') {
        return 'gap-1 px-1.5 py-0.5 text-[10px] font-medium leading-none';
    }

    return 'gap-1.5 px-2.5 py-0.5 text-[11px] font-medium';
});

const iconClasses = computed(() => {
    if (props.size === 'hero') {
        return 'h-3.5 w-3.5';
    }

    if (props.size === 'sm') {
        return 'h-2.5 w-2.5';
    }

    return 'h-3 w-3';
});
</script>

<template>
    <span
        :class="[
            'relative inline-flex shrink-0 items-center overflow-hidden rounded-full border select-none',
            surfaceClasses,
            sizeClasses,
            size === 'hero' ? 'subscription-badge-hero' : '',
        ]"
    >
        <svg
            :class="[iconClasses, 'shrink-0']"
            viewBox="0 0 16 16"
            fill="none"
            aria-hidden="true"
        >
            <path
                d="M8 1.25L9.95 6.05L14.75 8L9.95 9.95L8 14.75L6.05 9.95L1.25 8L6.05 6.05L8 1.25Z"
                fill="currentColor"
                fill-opacity="0.92"
            />
        </svg>
        <span class="relative z-10">{{ displayLabel }}</span>
        <span
            v-if="size === 'hero'"
            aria-hidden="true"
            class="badge-sheen-layer pointer-events-none absolute inset-0"
        />
    </span>
</template>

<style scoped>
.badge-sheen-layer {
    background: linear-gradient(
        115deg,
        transparent 25%,
        rgba(255, 255, 255, 0.22) 50%,
        transparent 75%
    );
    transform: translateX(-120%);
    animation: badge-sheen 4.8s ease-in-out infinite;
}

@keyframes badge-sheen {
    0%,
    60% {
        transform: translateX(-120%);
    }
    100% {
        transform: translateX(120%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .badge-sheen-layer {
        animation: none;
        display: none;
    }
}
</style>
