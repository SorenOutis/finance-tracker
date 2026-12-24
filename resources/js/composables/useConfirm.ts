import { ref } from 'vue';

export interface ConfirmOptions {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
}

interface PendingConfirm extends ConfirmOptions {
    resolve: (value: boolean) => void;
}

const current = ref<PendingConfirm | null>(null);

export function useConfirm() {
    /**
     * Show an Apple HIG-style alert and resolve true when the user confirms.
     * Any previously pending request resolves false.
     */
    const confirm = (options: ConfirmOptions): Promise<boolean> =>
        new Promise((resolve) => {
            current.value?.resolve(false);
            current.value = { ...options, resolve };
        });

    const resolveConfirm = (value: boolean) => {
        const pending = current.value;
        current.value = null;
        pending?.resolve(value);
    };

    return {
        current,
        confirm,
        resolveConfirm,
    };
}
