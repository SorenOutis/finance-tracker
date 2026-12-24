import { nextTick, onBeforeUnmount, watch } from 'vue';
import type { Ref } from 'vue';

const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

/**
 * Keeps keyboard focus inside an open dialog, closes it on Escape and
 * restores focus to the trigger afterwards.
 */
export function useFocusTrap(
    open: Readonly<Ref<boolean>>,
    container: Ref<HTMLElement | null>,
    onClose: () => void,
): void {
    let previouslyFocused: HTMLElement | null = null;

    const focusableElements = (): HTMLElement[] => {
        if (!container.value) {
            return [];
        }

        return Array.from(
            container.value.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR),
        ).filter((element) => element.getClientRects().length > 0);
    };

    const onKeydown = (event: KeyboardEvent): void => {
        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
            return;
        }

        if (event.key !== 'Tab' || !container.value) {
            return;
        }

        const focusables = focusableElements();

        if (!focusables.length) {
            event.preventDefault();
            container.value.focus();
            return;
        }

        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        const active = document.activeElement as HTMLElement | null;
        const inside = active ? container.value.contains(active) : false;

        if (event.shiftKey && (!inside || active === first)) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (!inside || active === last)) {
            event.preventDefault();
            first.focus();
        }
    };

    watch(
        open,
        async (isOpen) => {
            if (isOpen) {
                previouslyFocused =
                    document.activeElement as HTMLElement | null;
                document.addEventListener('keydown', onKeydown);
                await nextTick();
                (focusableElements()[0] ?? container.value)?.focus();
            } else {
                document.removeEventListener('keydown', onKeydown);
                previouslyFocused?.focus();
                previouslyFocused = null;
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(() => {
        document.removeEventListener('keydown', onKeydown);
    });
}
