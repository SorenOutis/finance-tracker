<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { SectionTab } from '@/lib/sectionTabs';

defineProps<{ tabs: SectionTab[] }>();

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <nav
        aria-label="Section"
        class="inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-2xl border border-border/50 bg-muted/40 p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.title"
            :href="tab.href"
            :aria-current="isCurrentUrl(tab.href) ? 'page' : undefined"
            class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold whitespace-nowrap transition-colors"
            :class="
                isCurrentUrl(tab.href)
                    ? 'bg-card text-primary shadow-sm ring-1 ring-border/60'
                    : 'text-muted-foreground hover:bg-card/60 hover:text-foreground'
            "
        >
            <component :is="tab.icon" v-if="tab.icon" class="h-3.5 w-3.5" />
            {{ tab.title }}
        </Link>
    </nav>
</template>
