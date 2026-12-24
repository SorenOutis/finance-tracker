<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';
import {
    Tags,
    Plus,
    Trash2,
    Pencil,
    Search,
    X,
    Check,
    ShoppingCart,
    Utensils,
    MapPin,
    Heart,
    Home,
    Zap,
    Gift,
    TrendingUp,
    MoreHorizontal,
    ArrowDownRight,
    ArrowUpRight,
    CreditCard,
    CalendarClock,
    ReceiptText,
    BookOpen,
    Film,
    Briefcase,
    Laptop,
    Building,
} from 'lucide-vue-next';
import { ref, computed } from 'vue';
import CardGridSkeleton from '@/components/Skeletons/CardGridSkeleton.vue';
import HeroHeaderSkeleton from '@/components/Skeletons/HeroHeaderSkeleton.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { usePageLoading } from '@/composables/usePageLoading';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Category {
    id: number;
    name: string;
    type: 'income' | 'expense';
    color: string | null;
    icon: string | null;
    sort_order: number;
}

interface Props {
    incomeCategories: Category[];
    expenseCategories: Category[];
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Categories', href: '/categories' },
];

const typeTab = ref<'income' | 'expense'>('expense');
const showForm = ref(false);
const editingCat = ref<Category | null>(null);
const searchQuery = ref('');

const colorPalette = ['#3c4d3d', '#6d7767'];

const form = useForm({
    name: '',
    type: 'expense' as 'income' | 'expense',
    color: '#3c4d3d',
    icon: 'MoreHorizontal',
    sort_order: 0,
});

const { addToast } = useToast();
const { confirm } = useConfirm();

const openAddForm = (type: 'income' | 'expense') => {
    editingCat.value = null;
    form.reset();
    form.type = type;
    form.color = '#3c4d3d';
    showForm.value = true;
};

const openEditForm = (cat: Category) => {
    editingCat.value = cat;
    form.name = cat.name;
    form.type = cat.type;
    form.color = cat.color || '#3c4d3d';
    form.icon = cat.icon || 'MoreHorizontal';
    form.sort_order = cat.sort_order;
    showForm.value = true;
};

const closeForm = () => {
    showForm.value = false;
    editingCat.value = null;
    form.reset();
};

const formPanelRef = ref<HTMLElement | null>(null);

useFocusTrap(showForm, formPanelRef, closeForm);

const saveCategory = () => {
    if (!form.name.trim()) return;

    if (editingCat.value) {
        form.patch(`/categories/${editingCat.value.id}`, {
            onSuccess: () => {
                closeForm();
                addToast({
                    type: 'success',
                    title: 'Category Updated',
                    message: form.name,
                });
            },
        });
    } else {
        form.post('/categories', {
            onSuccess: () => {
                closeForm();
                addToast({
                    type: 'success',
                    title: 'Category Created',
                    message: form.name,
                });
            },
        });
    }
};

const deleteCategory = async (cat: Category) => {
    const confirmed = await confirm({
        title: `Delete "${cat.name}" category?`,
        confirmLabel: 'Delete',
        destructive: true,
    });
    if (!confirmed) return;
    router.delete(`/categories/${cat.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Category Deleted',
                message: `"${cat.name}" removed`,
            });
        },
    });
};

const seedDefaults = () => {
    router.post('/categories/seed-defaults', {}, { preserveScroll: true });
};

const allCategories = computed(() =>
    typeTab.value === 'income'
        ? props.incomeCategories
        : props.expenseCategories,
);

const filteredCategories = computed(() => {
    if (!searchQuery.value) return allCategories.value;
    const q = searchQuery.value.toLowerCase();
    return allCategories.value.filter((c) => c.name.toLowerCase().includes(q));
});

const iconComponents: Record<string, any> = {
    ShoppingCart,
    Utensils,
    MapPin,
    Heart,
    Home,
    Zap,
    Gift,
    TrendingUp,
    BookOpen: BookOpen,
    Film: Film,
    Briefcase: Briefcase,
    Laptop: Laptop,
    Building: Building,
    ShoppingBag: ShoppingCart,
    MoreHorizontal,
    ArrowDownRight,
    ArrowUpRight,
    CreditCard,
    CalendarClock,
    ReceiptText,
};

const getIcon = (iconName: string | null) => {
    return iconComponents[iconName || 'MoreHorizontal'] || MoreHorizontal;
};

const { isLoading } = usePageLoading();
</script>

<template>
    <Head title="Categories" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            v-if="isLoading"
            class="flex h-full flex-1 flex-col gap-5 p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
        >
            <HeroHeaderSkeleton />
            <CardGridSkeleton :count="6" />
        </div>
        <div
            v-else
            class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
        >
            <!-- Header -->
            <div
                class="animate-fade-up stagger-1 relative overflow-hidden rounded-3xl border border-border/50 bg-card p-4 sm:p-5"
            >
                <div
                    class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                >
                    <div class="flex-1">
                        <div class="mb-1 flex items-center gap-2">
                            <div
                                class="rounded-lg bg-primary/10 p-1 text-primary"
                            >
                                <Tags class="h-3.5 w-3.5" />
                            </div>
                            <span
                                class="text-[10px] font-bold text-muted-foreground/80"
                                >Management</span
                            >
                        </div>
                        <h1
                            class="font-display text-xl font-semibold sm:text-2xl"
                        >
                            Custom <span class="text-primary">Categories</span>
                        </h1>
                        <p
                            class="mt-1 text-[11px] font-medium text-muted-foreground sm:text-xs"
                        >
                            Create and manage your own income and expense
                            categories
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            @click="seedDefaults"
                            class="rounded-lg border border-border/40 bg-card px-3 py-2 text-[10px] font-bold transition-colors hover:bg-accent/30"
                        >
                            Seed Defaults
                        </button>
                        <button
                            @click="openAddForm(typeTab)"
                            class="flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-[10px] font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90"
                        >
                            <Plus class="h-3.5 w-3.5" /> Add
                            {{ typeTab === 'income' ? 'Income' : 'Expense' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Type Tabs + Search -->
            <div
                class="animate-fade-up stagger-2 flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
            >
                <div
                    class="flex items-center gap-1 rounded-xl border border-border/30 bg-muted/30 p-0.5"
                >
                    <button
                        @click="typeTab = 'expense'"
                        class="rounded-lg px-4 py-2 text-[10px] font-bold transition-colors"
                        :class="
                            typeTab === 'expense'
                                ? 'bg-card text-foreground shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        Expenses
                    </button>
                    <button
                        @click="typeTab = 'income'"
                        class="rounded-lg px-4 py-2 text-[10px] font-bold transition-colors"
                        :class="
                            typeTab === 'income'
                                ? 'bg-card text-foreground shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        Income
                    </button>
                </div>
                <div class="relative max-w-60">
                    <Search
                        class="absolute top-1/2 left-2.5 h-3 w-3 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search"
                        aria-label="Search categories"
                        class="w-full rounded-lg border border-border/40 bg-muted/20 py-1.5 pr-2.5 pl-7 text-[10px] font-medium outline-none focus:border-primary/40"
                    />
                </div>
            </div>

            <!-- Category Grid -->
            <div
                v-if="filteredCategories.length"
                class="animate-fade-up stagger-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4"
            >
                <div
                    v-for="cat in filteredCategories"
                    :key="cat.id"
                    class="group relative cursor-pointer rounded-xl border border-border/20 bg-card p-3 transition-colors hover:border-border/40 hover:shadow-md"
                >
                    <div class="mb-2 flex items-center gap-2.5">
                        <div
                            class="flex h-8 w-8 items-center justify-center rounded-lg text-white"
                            :style="{ backgroundColor: cat.color || '#3c4d3d' }"
                        >
                            <component
                                :is="getIcon(cat.icon)"
                                class="h-4 w-4"
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[11px] font-bold">
                                {{ cat.name }}
                            </p>
                            <p
                                class="text-[8px] font-bold text-muted-foreground/60"
                            >
                                {{ cat.type }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="absolute top-2 right-2 flex items-center gap-0.5 transition-opacity md:opacity-0 md:group-hover:opacity-100"
                    >
                        <button
                            @click="openEditForm(cat)"
                            :aria-label="`Edit ${cat.name}`"
                            class="rounded p-1 transition-colors hover:bg-muted/40"
                        >
                            <Pencil class="h-3 w-3 text-muted-foreground" />
                        </button>
                        <button
                            @click="deleteCategory(cat)"
                            :aria-label="`Delete ${cat.name}`"
                            class="rounded p-1 transition-colors hover:bg-destructive/10"
                        >
                            <Trash2 class="h-3 w-3 text-destructive/70" />
                        </button>
                    </div>
                    <div class="flex items-center gap-1">
                        <span
                            class="h-3 w-3 rounded-full"
                            :style="{ backgroundColor: cat.color || '#3c4d3d' }"
                        ></span>
                        <span class="text-[8px] text-muted-foreground"
                            >Order: {{ cat.sort_order }}</span
                        >
                    </div>
                </div>
            </div>
            <div
                v-else
                class="animate-fade-up stagger-3 flex flex-col items-center justify-center py-16"
            >
                <div class="mb-3 rounded-full bg-muted/30 p-3">
                    <Tags class="h-8 w-8 text-muted-foreground/30" />
                </div>
                <h3 class="mb-1 text-sm font-bold">No categories yet</h3>
                <p class="mb-3 text-[11px] text-muted-foreground">
                    Create your first category to get started
                </p>
                <button
                    @click="openAddForm(typeTab)"
                    class="flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-[10px] font-bold text-primary-foreground"
                >
                    <Plus class="h-3.5 w-3.5" /> Add Category
                </button>
            </div>
        </div>
    </AppLayout>

    <!-- Add/Edit Modal -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200"
            leave-active-class="transition duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showForm"
                @click="closeForm"
                aria-hidden="true"
                class="fixed inset-0 z-50 bg-black/40 backdrop-blur-sm"
            ></div>
        </Transition>
        <Transition
            enter-active-class="transition duration-300 ease-out"
            leave-active-class="transition duration-200 ease-in"
            enter-from-class="opacity-0 scale-95 translate-y-4"
            leave-to-class="opacity-0 scale-95 translate-y-4"
        >
            <div
                v-if="showForm"
                class="fixed inset-0 z-[51] flex items-center justify-center p-4"
            >
                <div
                    ref="formPanelRef"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="category-form-title"
                    tabindex="-1"
                    class="w-full max-w-md rounded-2xl border border-border/40 bg-card p-5 shadow-2xl"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 id="category-form-title" class="text-sm font-bold">
                            {{ editingCat ? 'Edit Category' : 'Add Category' }}
                        </h3>
                        <button
                            @click="closeForm"
                            aria-label="Close"
                            class="rounded-lg p-1 transition-colors hover:bg-muted/40"
                        >
                            <X class="h-4 w-4 text-muted-foreground" />
                        </button>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold text-muted-foreground/80"
                                >Name</label
                            >
                            <input
                                v-model="form.name"
                                type="text"
                                placeholder="Category name"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] font-medium outline-none focus:border-primary/40"
                            />
                        </div>
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold text-muted-foreground/80"
                                >Type</label
                            >
                            <select
                                v-model="form.type"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] font-medium outline-none focus:border-primary/40"
                            >
                                <option value="expense">Expense</option>
                                <option value="income">Income</option>
                            </select>
                        </div>
                        <div>
                            <label
                                class="mb-1.5 block text-[9px] font-bold text-muted-foreground/80"
                                >Color</label
                            >
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="c in colorPalette"
                                    :key="c"
                                    @click="form.color = c"
                                    :aria-label="`Use color ${c}`"
                                    class="h-6 w-6 rounded-full border-2 transition-colors"
                                    :class="
                                        form.color === c
                                            ? 'border-foreground'
                                            : 'border-transparent'
                                    "
                                    :style="{ backgroundColor: c }"
                                >
                                    <Check
                                        v-if="form.color === c"
                                        class="mx-auto mt-0.5 h-3 w-3 text-white"
                                    />
                                </button>
                            </div>
                        </div>
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold text-muted-foreground/80"
                                >Sort Order</label
                            >
                            <input
                                v-model="form.sort_order"
                                type="number"
                                min="0"
                                class="w-20 rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] font-medium outline-none focus:border-primary/40"
                            />
                        </div>
                    </div>
                    <div
                        class="mt-5 flex justify-end gap-2 border-t border-border/20 pt-3"
                    >
                        <button
                            @click="closeForm"
                            aria-label="Close"
                            class="rounded-lg border border-border/40 px-3 py-1.5 text-[10px] font-semibold transition-colors hover:bg-muted/50"
                        >
                            Cancel
                        </button>
                        <button
                            @click="saveCategory"
                            class="rounded-lg bg-primary px-4 py-1.5 text-[10px] font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                            :disabled="!form.name.trim()"
                        >
                            {{
                                editingCat ? 'Save Changes' : 'Create Category'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
