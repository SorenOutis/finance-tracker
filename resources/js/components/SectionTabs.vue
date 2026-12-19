<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

type SectionTab = {
    title: string;
    href: string;
};

defineProps<{ tabs: SectionTab[] }>();

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <nav
        aria-label="Section"
        class="flex items-center gap-1 overflow-x-auto border-b border-border/50"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.title"
            :href="tab.href"
            class="shrink-0 border-b-2 px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-colors"
            :class="
                isCurrentUrl(tab.href)
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
        >
            {{ tab.title }}
        </Link>
    </nav>
</template>
