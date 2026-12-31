<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ref, onMounted, onBeforeUnmount } from 'vue';

const emit = defineEmits(['complete']);

const container = ref<HTMLElement | null>(null);
const textRef = ref<HTMLElement | null>(null);
const progressBarInner = ref<HTMLElement | null>(null);
const rippleRef = ref<HTMLElement | null>(null);

const page = usePage();
const text = String(page.props.name || 'FINORA').toUpperCase();
const characters = text.split('');

let reducedMotionTimer: number | undefined;

onMounted(() => {
    if (
        !container.value ||
        !textRef.value ||
        !progressBarInner.value ||
        !rippleRef.value
    )
        return;

    const chars = textRef.value.querySelectorAll('.char');
    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    // Respect reduced motion: show the brand mark and hand control back quickly.
    if (reduceMotion) {
        gsap.set(chars, { opacity: 1, y: 0 });
        gsap.set(progressBarInner.value, { scaleX: 1 });
        reducedMotionTimer = window.setTimeout(() => emit('complete'), 400);
        return;
    }

    const tl = gsap.timeline({
        onComplete: () => {
            // Ripple effect logic
            gsap.to(rippleRef.value, {
                duration: 0.8,
                ease: 'power2.inOut',
                onComplete: () => {
                    emit('complete');
                },
            });

            // Reverse ripple (out to in) logic using clip-path for a cleaner effect
            gsap.to(container.value, {
                clipPath: 'circle(0% at 50% 50%)',
                duration: 1,
                ease: 'expo.inOut',
            });
        },
    });

    // Initial state
    gsap.set(chars, { opacity: 0, y: 10 });
    gsap.set(progressBarInner.value, { scaleX: 0 });

    // Loading Bar Progress
    tl.to(progressBarInner.value, {
        scaleX: 1,
        duration: 2.2,
        ease: 'none',
        transformOrigin: 'left center',
    });

    // Reveal characters synced with progress after a small initial delay
    chars.forEach((char, index) => {
        tl.to(
            char,
            {
                opacity: 1,
                y: 0,
                duration: 0.3,
                ease: 'back.out(1.7)',
            },
            index * (1.8 / characters.length) + 0.4,
        ); // 0.4s delay, slightly faster reveal
    });
});

onBeforeUnmount(() => {
    if (reducedMotionTimer) {
        window.clearTimeout(reducedMotionTimer);
    }
});
</script>

<template>
    <div
        ref="container"
        class="fixed inset-0 z-[9999] flex flex-col items-center justify-center overflow-hidden bg-black"
        style="clip-path: circle(150% at 50% 50%)"
    >
        <div
            ref="rippleRef"
            class="pointer-events-none absolute inset-0 bg-transparent"
        ></div>

        <div class="relative flex flex-col items-center gap-6">
            <!-- Text Reveal -->
            <div
                ref="textRef"
                class="font-display flex items-center text-4xl font-semibold text-white select-none md:text-6xl"
            >
                <span
                    v-for="(char, index) in characters"
                    :key="index"
                    class="char inline-block"
                    style="opacity: 0"
                >
                    {{ char }}
                </span>
            </div>

            <!-- Loading Bar -->
            <div
                class="relative h-1 w-64 overflow-hidden rounded-full bg-white/10 md:w-80"
            >
                <div
                    ref="progressBarInner"
                    class="absolute inset-y-0 left-0 w-full origin-left bg-white"
                ></div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.font-display {
    font-family:
        ui-sans-serif,
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        Roboto,
        'Helvetica Neue',
        Arial,
        'Noto Sans',
        sans-serif;
}
</style>
