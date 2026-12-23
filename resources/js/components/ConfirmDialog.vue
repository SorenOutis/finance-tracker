<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirm } from '@/composables/useConfirm';

const { current, resolveConfirm } = useConfirm();
</script>

<template>
    <Dialog
        v-if="current"
        :open="true"
        @update:open="(open: boolean) => !open && resolveConfirm(false)"
    >
        <DialogContent
            :show-close-button="false"
            class="max-w-[300px] gap-0 overflow-hidden rounded-2xl border-border/60 bg-card p-0 text-center shadow-2xl sm:max-w-[300px]"
        >
            <div class="px-4 pt-4 pb-3.5">
                <DialogTitle
                    class="text-[15px] leading-snug font-semibold text-foreground"
                >
                    {{ current.title }}
                </DialogTitle>
                <DialogDescription
                    class="mt-1 text-[12px] leading-snug text-muted-foreground"
                    :class="!current.description && 'sr-only'"
                >
                    {{ current.description || current.title }}
                </DialogDescription>
            </div>
            <div class="grid grid-cols-2 border-t border-border/60">
                <button
                    type="button"
                    class="min-h-11 border-r border-border/60 py-2.5 text-[13px] font-medium text-foreground transition-colors hover:bg-muted/60 active:bg-muted"
                    @click="resolveConfirm(false)"
                >
                    {{ current.cancelLabel || 'Cancel' }}
                </button>
                <button
                    type="button"
                    class="min-h-11 py-2.5 text-[13px] font-semibold transition-colors"
                    :class="
                        current.destructive
                            ? 'text-destructive hover:bg-destructive/10 active:bg-destructive/15'
                            : 'text-primary hover:bg-muted/60 active:bg-muted'
                    "
                    @click="resolveConfirm(true)"
                >
                    {{ current.confirmLabel || 'Confirm' }}
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
