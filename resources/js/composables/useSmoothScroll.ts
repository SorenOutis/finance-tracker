import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import { ref, onMounted, onUnmounted } from 'vue';

export function useSmoothScroll() {
    const lenis = ref<Lenis | null>(null);

    onMounted(() => {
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
        let rafId = 0;
        const raf = (time: number) => {
            instance.raf(time);
            rafId = requestAnimationFrame(raf);
        };

        rafId = requestAnimationFrame(raf);

        onUnmounted(() => {
            cancelAnimationFrame(rafId);
            instance.destroy();
            ScrollTrigger.getAll().forEach((t) => t.kill());
        });
    });

    return {
        lenis,
    };
}
