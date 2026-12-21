<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted } from 'vue';

interface OnboardingStep {
    title: string;
    description: string;
    targetClass?: string;
}

const props = defineProps<{
    show: boolean;
    step: number;
    total: number;
    currentStep: OnboardingStep;
    tooltipStyle: Record<string, string>;
    tooltipSide: 'top' | 'bottom';
}>();

const emit = defineEmits<{
    next: [];
    prev: [];
    close: [];
}>();

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && props.show) {
        emit('close');
    }
};

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <!-- Backdrop -->
    <Transition
        enter-active-class="transition-opacity duration-500"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-500"
        leave-to-class="opacity-0"
    >
        <div
            v-if="show && step > 0"
            class="pointer-events-auto fixed inset-0 z-[50] bg-black/80 backdrop-blur-[2px]"
            @click="emit('close')"
        ></div>
    </Transition>

    <!-- Tooltip -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="scale-95 opacity-0"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="scale-95 opacity-0"
        >
            <div
                v-if="show"
                :style="tooltipStyle"
                class="fixed z-[200] w-full px-6 transition-colors duration-500 ease-in-out sm:px-0"
            >
                <div
                    class="relative mx-auto max-w-full overflow-visible rounded-xl bg-card p-6 text-foreground shadow-lg"
                >
                    <!-- Arrow/Beak -->
                    <div
                        v-if="step !== 1 && step !== total"
                        :class="[
                            'absolute left-1/2 h-4 w-4 -translate-x-1/2 rotate-45 bg-card transition-colors duration-500',
                            tooltipSide === 'top' ? '-top-2' : '-bottom-2',
                        ]"
                    ></div>

                    <!-- Close button -->
                    <button
                        type="button"
                        aria-label="Close tour"
                        @click="emit('close')"
                        class="absolute top-4 right-4 text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <X class="h-4 w-4" />
                    </button>

                    <div class="text-left">
                        <div class="animate-fade-up">
                            <h2 class="mb-2 pr-6 text-xl font-bold">
                                {{ currentStep.title }}
                            </h2>
                            <p
                                class="text-sm leading-relaxed text-muted-foreground"
                            >
                                {{ currentStep.description }}
                            </p>
                        </div>

                        <div class="mt-8 flex items-center justify-between">
                            <span
                                class="text-xs font-bold text-muted-foreground"
                            >
                                {{ step }} of {{ total }}
                            </span>

                            <div class="flex gap-2">
                                <button
                                    v-if="step > 1"
                                    type="button"
                                    @click="emit('prev')"
                                    class="rounded-lg border border-border px-4 py-2 text-xs font-bold transition-colors hover:bg-muted"
                                >
                                    ← Previous
                                </button>
                                <button
                                    type="button"
                                    @click="emit('next')"
                                    class="rounded-lg border-none bg-primary px-6 py-2 text-xs font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    {{
                                        step === total
                                            ? 'Get Started'
                                            : 'Next →'
                                    }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
