<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { computed, reactive, watch } from 'vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

export type NavGroup = {
    title: string;
    items: NavItem[];
};

const props = withDefaults(
    defineProps<{
        items?: NavItem[];
        groups?: NavGroup[];
    }>(),
    {
        items: () => [],
        groups: () => [],
    },
);

const { isCurrentUrl } = useCurrentUrl();
const { state } = useSidebar();

const navGroups = computed<NavGroup[]>(() => {
    if (props.groups.length > 0) {
        return props.groups;
    }

    return [{ title: 'Platform', items: props.items }];
});

const openGroups = reactive<Record<string, boolean>>({});

const itemIsActive = (item: NavItem) =>
    isCurrentUrl(item.href) ||
    (item.match ?? []).some((path) => isCurrentUrl(path));

const groupHasActiveItem = (group: NavGroup) =>
    group.items.some((item) => itemIsActive(item));

const isGroupOpen = (title: string) => {
    if (!title || state.value === 'collapsed') {
        return true;
    }

    if (openGroups[title] === undefined) {
        const group = navGroups.value.find((g) => g.title === title);
        openGroups[title] = group ? groupHasActiveItem(group) : false;
    }

    return openGroups[title];
};

const toggleGroup = (title: string) => {
    openGroups[title] = !isGroupOpen(title);
};

watch(
    () => navGroups.value,
    (groups) => {
        groups.forEach((group) => {
            if (groupHasActiveItem(group)) {
                openGroups[group.title] = true;
            }
        });
    },
    { immediate: true },
);
</script>

<template>
    <SidebarGroup
        v-for="group in navGroups"
        :key="group.title || 'main'"
        class="px-2 py-0.5"
    >
        <SidebarGroupLabel v-if="group.title" as-child>
            <button
                type="button"
                class="w-full cursor-pointer justify-between text-left hover:text-sidebar-foreground"
                :aria-expanded="isGroupOpen(group.title)"
                @click="toggleGroup(group.title)"
            >
                <span>{{ group.title }}</span>
                <ChevronDown
                    class="transition-transform duration-200"
                    :class="isGroupOpen(group.title) ? '' : '-rotate-90'"
                />
            </button>
        </SidebarGroupLabel>
        <SidebarMenu
            v-show="isGroupOpen(group.title)"
            class="transition-colors duration-200"
        >
            <SidebarMenuItem v-for="item in group.items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="itemIsActive(item)"
                    :tooltip="item.title"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
