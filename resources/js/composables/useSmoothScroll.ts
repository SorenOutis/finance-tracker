import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import { onMounted, onUnmounted, ref } from 'vue';

// One Lenis instance is shared by every component that asks for it.
const lenis = ref<Lenis | null>(null);
let callers = 0;
let rafId = 0;

export function useSmoothScroll() {
    onMounted(() => {
        callers++;

        if (callers > 1) {
            return;
        }

        gsap.registerPlugin(ScrollTrigger);

        const instance = new Lenis({
            duration: 1.2,
            easing: (t: number) => Math.min(1, 1.001 - 2 ** (-10 * t)),
            orientation: 'vertical',
            gestureOrientation: 'vertical',
            smoothWheel: true,
            wheelMultiplier: 1,
            touchMultiplier: 1,
            infinite: false,
        });

        lenis.value = instance;

        // Sync Lenis with GSAP ScrollTrigger
        instance.on('scroll', ScrollTrigger.update);

        // RAF loop with cancellation on unmount
        const raf = (time: number) => {
            instance.raf(time);
            rafId = requestAnimationFrame(raf);
        };

        rafId = requestAnimationFrame(raf);
    });

    onUnmounted(() => {
        callers--;

        if (callers > 0) {
            return;
        }

        cancelAnimationFrame(rafId);
        lenis.value?.destroy();
        lenis.value = null;
        ScrollTrigger.getAll().forEach((t) => t.kill());
    });

    return {
        lenis,
    };
}
