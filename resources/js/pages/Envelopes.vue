<script setup lang="ts">
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import {
    PiggyBank,
    Plus,
    Trash2,
    Target,
    Wallet,
    Home,
    ShoppingCart,
    Heart,
    MapPin,
    ShieldCheck,
    ChevronRight,
    X,
    ArrowDownRight,
    CreditCard,
    Check,
} from 'lucide-vue-next';
import { ref, computed } from 'vue';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { formatCurrency } from '@/utils/currency';

interface AccountRef {
    id: number;
    name: string;
    type: string;
    color: string | null;
}
interface Envelope {
    id: number;
    name: string;
    target_amount: number;
    current_amount: number;
    color: string | null;
    icon: string | null;
    deadline: string | null;
    account_id: number | null;
    sort_order: number;
    progress: number;
}

interface Props {
    envelopes: Envelope[];
    accounts: AccountRef[];
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Envelopes', href: '/envelopes' },
];

const showForm = ref(false);
const showAllocate = ref(false);
const allocateEnv = ref<Envelope | null>(null);
const editingEnv = ref<Envelope | null>(null);

const colorPalette = [
    '#6366F1',
    '#10B981',
    '#F59E0B',
    '#EF4444',
    '#8B5CF6',
    '#EC4899',
    '#3B82F6',
    '#14B8A6',
    '#F97316',
];

const { addToast } = useToast();
const iconMap: Record<string, any> = {
    PiggyBank,
    Home,
    ShoppingCart,
    Heart,
    MapPin,
    ShieldCheck,
    Target,
    Wallet,
};

const form = useForm({
    name: '',
    target_amount: '',
    current_amount: '',
    color: '#6366F1',
    icon: 'PiggyBank',
    deadline: '',
    account_id: '',
});

const allocateForm = useForm({ amount: '', from_account_id: '' });

const totalSaved = computed(() =>
    props.envelopes.reduce((s, e) => s + e.current_amount, 0),
);
const totalTarget = computed(() =>
    props.envelopes.reduce((s, e) => s + e.target_amount, 0),
);

const openAddForm = () => {
    editingEnv.value = null;
    form.reset();
    form.color = '#6366F1';
    form.icon = 'PiggyBank';
    showForm.value = true;
};

const openEditForm = (env: Envelope) => {
    editingEnv.value = env;
    form.name = env.name;
    form.target_amount = String(env.target_amount);
    form.current_amount = String(env.current_amount);
    form.color = env.color || '#6366F1';
    form.icon = env.icon || 'PiggyBank';
    form.deadline = env.deadline || '';
    form.account_id = env.account_id ? String(env.account_id) : '';
    showForm.value = true;
};

const closeForm = () => {
    showForm.value = false;
    editingEnv.value = null;
    form.reset();
};

const saveEnvelope = () => {
    if (!form.name || !form.target_amount) return;
    if (editingEnv.value) {
        form.patch(`/envelopes/${editingEnv.value.id}`, {
            onSuccess: () => {
                closeForm();
                addToast({
                    type: 'success',
                    title: 'Envelope Updated',
                    message: form.name,
                });
            },
        });
    } else {
        form.post('/envelopes', {
            onSuccess: () => {
                closeForm();
                addToast({
                    type: 'success',
                    title: 'Envelope Created',
                    message: form.name,
                });
            },
        });
    }
};

const deleteEnv = (id: number) => {
    if (!confirm('Delete this envelope?')) return;
    router.delete(`/envelopes/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'info',
                title: 'Envelope Deleted',
                message: 'Savings envelope removed',
            });
        },
    });
};

const openAllocate = (env: Envelope) => {
    allocateEnv.value = env;
    allocateForm.reset();
    allocateForm.from_account_id = env.account_id ? String(env.account_id) : '';
    showAllocate.value = true;
};

const doAllocate = () => {
    if (!allocateEnv.value || !allocateForm.amount) return;
    allocateForm.post(`/envelopes/${allocateEnv.value.id}/allocate`, {
        onSuccess: () => {
            showAllocate.value = false;
            const envName = allocateEnv.value?.name || 'Envelope';
            allocateEnv.value = null;
            addToast({
                type: 'success',
                title: 'Money Allocated',
                message: `₱${Number(allocateForm.amount).toLocaleString()} to ${envName}`,
            });
        },
    });
};

const getIcon = (icon: string | null) =>
    iconMap[icon || 'PiggyBank'] || PiggyBank;
</script>

<template>
    <Head title="Envelopes" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
        >
            <!-- Header -->
            <div
                class="animate-fade-up stagger-1 relative overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:p-5"
            >
                <div
                    class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                >
                    <div class="flex-1">
                        <div class="mb-1 flex items-center gap-2">
                            <div
                                class="rounded-lg bg-primary/10 p-1 text-primary"
                            >
                                <PiggyBank class="h-3.5 w-3.5" />
                            </div>
                            <span
                                class="text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                                >Savings</span
                            >
                        </div>
                        <h1
                            class="font-display text-xl font-black tracking-tight sm:text-2xl"
                        >
                            Savings <span class="text-primary">Envelopes</span>
                        </h1>
                        <p
                            class="mt-1 text-[11px] font-medium text-muted-foreground sm:text-xs"
                        >
                            Allocate money toward specific goals and track your
                            progress
                        </p>
                    </div>
                    <button
                        @click="openAddForm"
                        class="flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-[10px] font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90"
                    >
                        <Plus class="h-3.5 w-3.5" /> New Envelope
                    </button>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Link
                        href="/wallets"
                        class="flex items-center gap-1 rounded-full border border-border/60 bg-muted/30 px-2.5 py-1 text-[10px] font-bold transition-all hover:bg-muted/60"
                        ><CreditCard class="h-3 w-3" /> Wallets
                        <ChevronRight class="h-2.5 w-2.5"
                    /></Link>
                    <Link
                        href="/dashboard"
                        class="flex items-center gap-1 rounded-full border border-border/60 bg-muted/30 px-2.5 py-1 text-[10px] font-bold transition-all hover:bg-muted/60"
                        ><Target class="h-3 w-3" /> Goals
                        <ChevronRight class="h-2.5 w-2.5"
                    /></Link>
                </div>
            </div>

            <!-- Summary Stats -->
            <div class="animate-fade-up stagger-2 grid grid-cols-3 gap-3">
                <div class="surface-card p-3 text-center">
                    <p
                        class="text-[9px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Envelopes
                    </p>
                    <p class="mt-1 text-lg font-black">
                        {{ props.envelopes.length }}
                    </p>
                </div>
                <div class="surface-card p-3 text-center">
                    <p
                        class="text-[9px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Saved
                    </p>
                    <p class="mt-1 text-lg font-black text-emerald-500">
                        {{ formatCurrency(totalSaved) }}
                    </p>
                </div>
                <div class="surface-card p-3 text-center">
                    <p
                        class="text-[9px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Progress
                    </p>
                    <p class="mt-1 text-lg font-black">
                        {{
                            totalTarget > 0
                                ? Math.round((totalSaved / totalTarget) * 100)
                                : 0
                        }}%
                    </p>
                </div>
            </div>

            <!-- Envelope Grid -->
            <div
                v-if="props.envelopes.length"
                class="animate-fade-up stagger-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
            >
                <div
                    v-for="env in props.envelopes"
                    :key="env.id"
                    class="group relative rounded-xl border border-border/20 bg-card p-4 transition-all hover:shadow-md"
                >
                    <div class="mb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div
                                class="flex h-8 w-8 items-center justify-center rounded-lg text-white"
                                :style="{
                                    backgroundColor: env.color || '#6366F1',
                                }"
                            >
                                <component
                                    :is="getIcon(env.icon)"
                                    class="h-4 w-4"
                                />
                            </div>
                            <div>
                                <p
                                    class="max-w-[100px] truncate text-[11px] font-bold"
                                >
                                    {{ env.name }}
                                </p>
                                <p
                                    v-if="env.deadline"
                                    class="text-[8px] text-muted-foreground"
                                >
                                    Due {{ env.deadline }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-0.5 opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"
                        >
                            <button
                                @click="openAllocate(env)"
                                class="rounded p-1 transition-colors hover:bg-emerald-500/10"
                                title="Add money"
                            >
                                <ArrowDownRight
                                    class="h-3 w-3 text-emerald-500"
                                />
                            </button>
                            <button
                                @click="openEditForm(env)"
                                class="rounded p-1 transition-colors hover:bg-muted/40"
                            >
                                <svg
                                    class="h-3 w-3 text-muted-foreground"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path
                                        d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"
                                    />
                                    <path
                                        d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"
                                    />
                                </svg>
                            </button>
                            <button
                                @click="deleteEnv(env.id)"
                                class="rounded p-1 transition-colors hover:bg-destructive/10"
                            >
                                <Trash2 class="h-3 w-3 text-destructive/70" />
                            </button>
                        </div>
                    </div>
                    <p
                        class="font-mono text-lg font-black"
                        :style="{ color: env.color || '#6366F1' }"
                    >
                        {{ formatCurrency(env.current_amount) }}
                    </p>
                    <div
                        class="mt-2 h-2 overflow-hidden rounded-full bg-muted/30"
                    >
                        <div
                            class="h-full rounded-full transition-all"
                            :style="{
                                width:
                                    Math.min(
                                        100,
                                        (env.current_amount /
                                            Math.max(1, env.target_amount)) *
                                            100,
                                    ) + '%',
                                backgroundColor: env.color || '#6366F1',
                            }"
                        ></div>
                    </div>
                    <div class="mt-1 flex justify-between">
                        <span class="text-[9px] text-muted-foreground"
                            >{{
                                Math.round(
                                    (env.current_amount /
                                        Math.max(1, env.target_amount)) *
                                        100,
                                )
                            }}%</span
                        ><span
                            class="font-mono text-[9px] text-muted-foreground"
                            >{{ formatCurrency(env.target_amount) }}</span
                        >
                    </div>
                </div>
            </div>

            <div
                v-else
                class="animate-fade-up stagger-3 flex flex-col items-center justify-center py-16"
            >
                <div class="mb-3 rounded-full bg-muted/30 p-3">
                    <PiggyBank class="h-8 w-8 text-muted-foreground/30" />
                </div>
                <h3 class="mb-1 text-sm font-bold">No envelopes yet</h3>
                <p class="mb-3 text-[11px] text-muted-foreground">
                    Create savings envelopes to allocate money toward your goals
                </p>
                <button
                    @click="openAddForm"
                    class="flex items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-[10px] font-bold text-primary-foreground"
                >
                    <Plus class="h-3.5 w-3.5" /> New Envelope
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
                    class="w-full max-w-md rounded-2xl border border-border/40 bg-card p-5 shadow-2xl"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-bold">
                            {{ editingEnv ? 'Edit Envelope' : 'New Envelope' }}
                        </h3>
                        <button
                            @click="closeForm"
                            class="rounded-lg p-1 hover:bg-muted/40"
                        >
                            <X class="h-4 w-4 text-muted-foreground" />
                        </button>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >Name</label
                            ><input
                                v-model="form.name"
                                placeholder="e.g. Emergency Fund"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label
                                    class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                    >Target</label
                                ><input
                                    v-model="form.target_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                                />
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                    >Current</label
                                ><input
                                    v-model="form.current_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                                />
                            </div>
                        </div>
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >Deadline (optional)</label
                            ><input
                                v-model="form.deadline"
                                type="date"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                            />
                        </div>
                        <div>
                            <label
                                class="mb-1.5 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >Color</label
                            >
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="c in colorPalette"
                                    :key="c"
                                    @click="form.color = c"
                                    class="h-6 w-6 rounded-full border-2 transition-all"
                                    :class="
                                        form.color === c
                                            ? 'scale-110 border-foreground'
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
                                class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >Wallet (optional)</label
                            ><select
                                v-model="form.account_id"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                            >
                                <option value="">No wallet</option>
                                <option
                                    v-for="a in props.accounts"
                                    :key="a.id"
                                    :value="a.id"
                                >
                                    {{ a.name }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div
                        class="mt-5 flex justify-end gap-2 border-t border-border/20 pt-3"
                    >
                        <button
                            @click="closeForm"
                            class="rounded-lg border border-border/40 px-3 py-1.5 text-[10px] font-semibold hover:bg-muted/50"
                        >
                            Cancel
                        </button>
                        <button
                            @click="saveEnvelope"
                            class="rounded-lg bg-primary px-4 py-1.5 text-[10px] font-bold text-primary-foreground hover:bg-primary/90"
                            :disabled="!form.name || !form.target_amount"
                        >
                            {{ editingEnv ? 'Save' : 'Create' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>

    <!-- Allocate Modal -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200"
            leave-active-class="transition duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showAllocate"
                @click="showAllocate = false"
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
                v-if="showAllocate && allocateEnv"
                class="fixed inset-0 z-[51] flex items-center justify-center p-4"
            >
                <div
                    class="w-full max-w-sm rounded-2xl border border-border/40 bg-card p-5 shadow-2xl"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-bold">
                            Add to "{{ allocateEnv.name }}"
                        </h3>
                        <button
                            @click="showAllocate = false"
                            class="rounded-lg p-1 hover:bg-muted/40"
                        >
                            <X class="h-4 w-4 text-muted-foreground" />
                        </button>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >Amount</label
                            ><input
                                v-model="allocateForm.amount"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0.00"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                            />
                        </div>
                        <div>
                            <label
                                class="mb-1 block text-[9px] font-bold tracking-wider text-muted-foreground/80 uppercase"
                                >From Wallet (optional)</label
                            ><select
                                v-model="allocateForm.from_account_id"
                                class="w-full rounded-lg border border-border/40 bg-background px-3 py-2 text-[12px] outline-none focus:border-primary/40"
                            >
                                <option value="">No wallet</option>
                                <option
                                    v-for="a in props.accounts"
                                    :key="a.id"
                                    :value="a.id"
                                >
                                    {{ a.name }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div
                        class="mt-5 flex justify-end gap-2 border-t border-border/20 pt-3"
                    >
                        <button
                            @click="showAllocate = false"
                            class="rounded-lg border border-border/40 px-3 py-1.5 text-[10px] font-semibold hover:bg-muted/50"
                        >
                            Cancel
                        </button>
                        <button
                            @click="doAllocate"
                            class="rounded-lg bg-emerald-500 px-4 py-1.5 text-[10px] font-bold text-white transition-all hover:bg-emerald-600"
                            :disabled="!allocateForm.amount"
                        >
                            Allocate
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
