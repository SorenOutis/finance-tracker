import { useStorage } from '@vueuse/core';
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';

/**
 * Owns the dashboard guided tour and welcome modal state. Scroll locking,
 * positioning listeners, smooth scrolling and timers are cleaned up when the
 * dashboard unmounts.
 */
export function useDashboardOnboarding(justOnboarded: () => boolean) {
    const tourSeen = useStorage('seen-tour-dashboard', false);
    const showWelcomeModal = useStorage('show-welcome-modal-v1', true);
    const showOnboarding = ref(false);
    const onboardingStep = ref(1);
    const totalOnboardingSteps = 5;
    const tooltipStyle = ref<Record<string, string>>({
        top: '50%',
        left: '50%',
        transform: 'translate(-50%, -50%)',
        width: 'calc(100vw - 48px)',
        maxWidth: '400px',
        position: 'fixed',
    });
    const tooltipSide = ref<'top' | 'bottom'>('bottom');

    const updateTooltipPosition = () => {
        if (!showOnboarding.value) return;

        if (onboardingStep.value === 1 || onboardingStep.value === 5) {
            tooltipStyle.value = {
                top: '50%',
                left: '50%',
                transform: 'translate(-50%, -50%)',
                width: 'calc(100vw - 48px)',
                maxWidth: '400px',
                position: 'fixed',
            };
            tooltipSide.value = 'bottom';
            return;
        }

        const target = document.querySelector(
            `.onboarding-target-${onboardingStep.value}`,
        );
        if (target) {
            const rect = target.getBoundingClientRect();
            const isSmallScreen = window.innerWidth < 640;
            const spaceBelow = window.innerHeight - rect.bottom;
            const positionAbove = spaceBelow < 250;
            tooltipSide.value = positionAbove ? 'bottom' : 'top';

            tooltipStyle.value = {
                top: positionAbove
                    ? `${rect.top - 20}px`
                    : `${rect.bottom + 20}px`,
                left: isSmallScreen ? '50%' : `${rect.left + rect.width / 2}px`,
                transform: `translate(-50%, ${positionAbove ? '-100%' : '0'})`,
                maxWidth: isSmallScreen ? 'calc(100vw - 48px)' : '320px',
                position: 'fixed',
            };
        }
    };

    const completeOnboarding = () => {
        showOnboarding.value = false;
        onboardingStep.value = 1;
        tourSeen.value = true;
    };

    const nextOnboardingStep = () => {
        if (onboardingStep.value < totalOnboardingSteps) {
            onboardingStep.value++;
        } else {
            completeOnboarding();
        }
    };

    const prevOnboardingStep = () => {
        if (onboardingStep.value > 1) {
            onboardingStep.value--;
        }
    };

    // Timers are tracked so onboarding can never touch a detached component.
    const pendingTimeouts = new Set<ReturnType<typeof setTimeout>>();
    const scheduleTimeout = (callback: () => void, delay: number) => {
        const id = setTimeout(() => {
            pendingTimeouts.delete(id);
            callback();
        }, delay);
        pendingTimeouts.add(id);
    };
    const clearPendingTimeouts = () => {
        pendingTimeouts.forEach((id) => clearTimeout(id));
        pendingTimeouts.clear();
    };

    watch(onboardingStep, (newStep) => {
        scheduleTimeout(() => {
            const target = document.querySelector(
                `.onboarding-target-${newStep}`,
            );
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                scheduleTimeout(updateTooltipPosition, 400);
            } else {
                updateTooltipPosition();
            }
        }, 100);
    });

    const handleResize = () => updateTooltipPosition();
    const handleScroll = () => {
        if (showOnboarding.value) {
            updateTooltipPosition();
        }
    };
    const handleKeydown = (event: KeyboardEvent) => {
        if (event.key === 'Escape' && showOnboarding.value) {
            completeOnboarding();
        }
    };

    onMounted(() => {
        window.addEventListener('resize', handleResize);
        window.addEventListener('scroll', handleScroll, { passive: true });
        window.addEventListener('keydown', handleKeydown);

        // Freshly onboarded users go straight into the guided tour.
        if (justOnboarded()) {
            showWelcomeModal.value = false;
            onboardingStep.value = 1;
            showOnboarding.value = true;
            scheduleTimeout(updateTooltipPosition, 400);
        } else if (!tourSeen.value && !showWelcomeModal.value) {
            onboardingStep.value = 1;
            showOnboarding.value = true;
            updateTooltipPosition();
        }
    });

    onBeforeUnmount(() => {
        window.removeEventListener('resize', handleResize);
        window.removeEventListener('scroll', handleScroll);
        window.removeEventListener('keydown', handleKeydown);
        clearPendingTimeouts();
    });

    const startOnboardingFromWelcome = () => {
        showWelcomeModal.value = false;
        onboardingStep.value = 1;
        showOnboarding.value = true;
        scheduleTimeout(updateTooltipPosition, 300);
    };

    const highlightClass = (targetStep: number) => {
        if (!showOnboarding.value || onboardingStep.value !== targetStep)
            return '';
        return `onboarding-target-${targetStep} relative z-[100] ring-4 ring-primary ring-offset-4 ring-offset-background rounded-[20px] transition-colors duration-500 bg-background pointer-events-auto`;
    };

    return {
        showWelcomeModal,
        showOnboarding,
        onboardingStep,
        totalOnboardingSteps,
        tooltipStyle,
        tooltipSide,
        updateTooltipPosition,
        completeOnboarding,
        nextOnboardingStep,
        prevOnboardingStep,
        startOnboardingFromWelcome,
        highlightClass,
    };
}
