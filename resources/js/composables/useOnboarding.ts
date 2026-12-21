import { useStorage } from '@vueuse/core';
import { ref, computed, watch, onBeforeUnmount } from 'vue';

export interface OnboardingStep {
    title: string;
    description: string;
    /** CSS selector for the target element (e.g. '.stats-grid', '#hero-section') */
    targetSelector?: string;
}

/**
 * Manages step navigation, tooltip positioning, highlight class generation,
 * and one-time "seen" persistence for contextual page tours.
 */
export function useOnboarding(
    steps: OnboardingStep[],
    storageKey: string,
    delay = 0,
) {
    const seen = useStorage(storageKey, false, localStorage);
    const showOnboarding = ref(false);
    const onboardingStep = ref(1);
    const totalSteps = steps.length;

    const tooltipStyle = ref<Record<string, string>>({
        top: '50%',
        left: '50%',
        transform: 'translate(-50%, -50%)',
        width: 'calc(100vw - 48px)',
        maxWidth: '400px',
        position: 'fixed',
    });
    const tooltipSide = ref<'top' | 'bottom'>('bottom');

    const currentStep = computed(() => steps[onboardingStep.value - 1]);

    const centerTooltip = () => {
        tooltipStyle.value = {
            top: '50%',
            left: '50%',
            transform: 'translate(-50%, -50%)',
            width: 'calc(100vw - 48px)',
            maxWidth: '400px',
            position: 'fixed',
        };
        tooltipSide.value = 'bottom';
    };

    /** Recompute tooltip position relative to the current step's target. Falls back to center if no target. */
    const updateTooltipPosition = () => {
        if (!showOnboarding.value) return;

        const step = steps[onboardingStep.value - 1];
        if (
            !step?.targetSelector ||
            onboardingStep.value === 1 ||
            onboardingStep.value === totalSteps
        ) {
            centerTooltip();
            return;
        }

        const target = document.querySelector(step.targetSelector);
        if (!target) {
            centerTooltip();
            return;
        }

        const rect = target.getBoundingClientRect();
        const isSmallScreen = window.innerWidth < 640;
        const spaceBelow = window.innerHeight - rect.bottom;
        const positionAbove = spaceBelow < 250;
        tooltipSide.value = positionAbove ? 'bottom' : 'top';

        const topPx = positionAbove
            ? `${rect.top - 20}px`
            : `${rect.bottom + 20}px`;
        const leftVal = isSmallScreen
            ? '50%'
            : `${rect.left + rect.width / 2}px`;
        const xform = `translate(-50%, ${positionAbove ? '-100%' : '0'})`;

        tooltipStyle.value = {
            top: topPx,
            left: leftVal,
            transform: xform,
            maxWidth: isSmallScreen ? 'calc(100vw - 48px)' : '320px',
            position: 'fixed',
        };
    };

    /** Dismiss the tour and remember that this page's tour was seen. */
    const completeOnboarding = () => {
        showOnboarding.value = false;
        onboardingStep.value = 1;
        seen.value = true;
    };

    /** Start the tour on first visit (per browser), after an optional delay. */
    const startIfUnseen = () => {
        if (seen.value) return;
        window.setTimeout(() => {
            if (seen.value) return;
            onboardingStep.value = 1;
            showOnboarding.value = true;
            window.setTimeout(updateTooltipPosition, 300);
        }, delay);
    };

    const nextStep = () => {
        if (onboardingStep.value < totalSteps) {
            onboardingStep.value++;
        } else {
            completeOnboarding();
        }
    };

    const prevStep = () => {
        if (onboardingStep.value > 1) {
            onboardingStep.value--;
        }
    };

    watch(onboardingStep, () => {
        setTimeout(() => {
            const step = steps[onboardingStep.value - 1];
            if (step?.targetSelector) {
                const target = document.querySelector(step.targetSelector);
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                    setTimeout(updateTooltipPosition, 400);
                    return;
                }
            }
            updateTooltipPosition();
        }, 100);
    });

    if (typeof window !== 'undefined') {
        window.addEventListener('resize', updateTooltipPosition);
        onBeforeUnmount(() => {
            window.removeEventListener('resize', updateTooltipPosition);
        });
    }

    /** Returns a class string that highlights the element for the given step index. */
    const highlightClass = (stepIndex: number) => {
        if (!showOnboarding.value || onboardingStep.value !== stepIndex)
            return '';
        return 'relative z-[100] rounded-[20px] bg-background ring-2 ring-primary ring-offset-4 ring-offset-background pointer-events-auto';
    };

    return {
        seen,
        showOnboarding,
        onboardingStep,
        totalSteps,
        currentStep,
        tooltipStyle,
        tooltipSide,
        completeOnboarding,
        startIfUnseen,
        nextStep,
        prevStep,
        highlightClass,
        updateTooltipPosition,
        steps,
    };
}
