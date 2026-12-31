<script setup lang="ts">
import {
    X,
    Calendar,
    FileText,
    ChevronRight,
    Wallet,
    ShoppingCart,
    Car,
    Home,
    Utensils,
    Coffee,
    Zap,
    Heart,
    Landmark,
    MoreHorizontal,
    Camera,
    ArrowDownRight,
    ArrowUpRight,
} from 'lucide-vue-next';
import { ref, computed, watch, nextTick } from 'vue';
import DatePickerSheet from '@/components/DatePickerSheet.vue';
import ReceiptScanner from '@/components/ReceiptScanner.vue';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { useHaptic } from '@/composables/useHaptic';
import { useSheetDrag } from '@/composables/useSheetDrag';

interface Account {
    id: number | string;
    name: string;
    type: string;
}

const props = defineProps<{
    open: boolean;
    type: 'income' | 'expense';
    title: string;
    accounts?: Account[];
    initialAmount?: string;
    initialCategory?: string;
    initialDate?: string;
    initialDescription?: string;
    initialAccountId?: string | number;
    errors?: Record<string, string>;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'submit', data: any): void;
}>();

const amount = ref('');
const date = ref(new Date().toISOString().split('T')[0]);
const category = ref('');
const description = ref('');
const accountId = ref<string | number>('');
const amountInput = ref<HTMLInputElement | null>(null);
const receiptFile = ref<File | null>(null);
const receiptPreview = ref<string | null>(null);
const showReceiptSection = ref(false);
const showDatePicker = ref(false);

const {
    sheetStyle,
    onHandleTouchStart,
    onHandleTouchMove,
    onHandleTouchEnd,
    registerDismiss,
} = useSheetDrag();
registerDismiss(() => emit('update:open', false));

const categories = computed(() => {
    if (props.type === 'income') {
        return [
            { name: 'Salary', icon: Wallet, color: 'bg-primary' },
            { name: 'Business', icon: Landmark, color: 'bg-primary' },
            { name: 'Investment', icon: Zap, color: 'bg-primary' },
            { name: 'Gift', icon: Heart, color: 'bg-primary' },
            { name: 'Other', icon: MoreHorizontal, color: 'bg-slate-500' },
        ];
    }
    return [
        { name: 'Dining', icon: Utensils, color: 'bg-primary' },
        { name: 'Shopping', icon: ShoppingCart, color: 'bg-primary' },
        { name: 'Travel', icon: Car, color: 'bg-primary' },
        { name: 'Housing', icon: Home, color: 'bg-destructive' },
        { name: 'Grocery', icon: ShoppingCart, color: 'bg-primary' },
        { name: 'Cafe', icon: Coffee, color: 'bg-primary' },
        { name: 'Health', icon: Heart, color: 'bg-destructive' },
        { name: 'Other', icon: MoreHorizontal, color: 'bg-slate-500' },
    ];
});

const quickAmounts = [50, 100, 500, 1000];

const sanitizeAmount = (raw: string) => {
    let v = raw.replace(/[^0-9.]/g, '');
    const firstDot = v.indexOf('.');
    if (firstDot !== -1) {
        v = v.slice(0, firstDot + 1) + v.slice(firstDot + 1).replace(/\./g, '');
        const [intPart, decPart] = v.split('.');
        v = intPart + '.' + (decPart ?? '').slice(0, 2);
    }
    return v;
};

const onAmountInput = (e: Event) => {
    amount.value = sanitizeAmount((e.target as HTMLInputElement).value);
};

const applyQuickAmount = (n: number) => {
    amount.value = String(n);
    amountInput.value?.focus();
};

const formatDateLabel = (dateStr: string) => {
    const d = new Date(dateStr);
    const today = new Date();
    if (d.toDateString() === today.toDateString()) return 'Today';
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
};

const close = () => {
    receiptFile.value = null;
    receiptPreview.value = null;
    showReceiptSection.value = false;
    emit('update:open', false);
};

const handleReceiptCaptured = (data: {
    photoBlob: Blob;
    previewUrl: string;
}) => {
    receiptFile.value = data.photoBlob as File;
    receiptPreview.value = data.previewUrl;
};

const handleReceiptClear = () => {
    receiptFile.value = null;
    receiptPreview.value = null;
};

const handleSubmit = () => {
    if (!amount.value || parseFloat(amount.value) <= 0) return;
    haptic.success();
    emit('submit', {
        amount: amount.value,
        date: date.value,
        category: category.value,
        description: description.value,
        account_id: accountId.value,
        receipt_photo: receiptFile.value,
    });
};

const haptic = useHaptic();

const errorList = computed(() => Object.values(props.errors ?? {}));

const submitDisabled = computed(
    () => !amount.value || parseFloat(amount.value) <= 0,
);

const accent = computed(() =>
    props.type === 'income'
        ? {
              fg: 'text-primary',
              soft: 'bg-primary/10',
              icon: ArrowDownRight,
              label: 'Amount Received',
              verb: 'Income',
          }
        : {
              fg: 'text-destructive',
              soft: 'bg-destructive/10',
              icon: ArrowUpRight,
              label: 'Amount Spent',
              verb: 'Expense',
          },
);

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            amount.value = props.initialAmount ?? '';
            category.value = props.initialCategory ?? '';
            date.value =
                props.initialDate ?? new Date().toISOString().split('T')[0];
            description.value = props.initialDescription ?? '';
            accountId.value =
                props.initialAccountId ||
                (props.accounts && props.accounts.length === 1
                    ? props.accounts[0].id
                    : '');
            nextTick(() => amountInput.value?.focus());
        }
    },
);
</script>

<template>
    <Dialog :open="open" @update:open="close">
        <DialogContent
            :showCloseButton="false"
            class="top-auto right-0 bottom-0 left-0 w-full max-w-none translate-x-0 translate-y-0 gap-0 overflow-hidden rounded-t-[24px] rounded-b-none border-0 bg-background p-0 shadow-2xl duration-300 data-[state=closed]:zoom-out-100 data-[state=closed]:slide-out-to-bottom data-[state=open]:zoom-in-100 data-[state=open]:slide-in-from-bottom md:top-1/2 md:right-auto md:bottom-auto md:left-1/2 md:max-w-130 md:-translate-x-1/2 md:-translate-y-1/2 md:rounded-3xl"
        >
            <!-- ============================================================
                 MOBILE LAYOUT (default, hidden on md+)
                 - Bottom sheet
                 - Hero amount, full-width inputs, finger-friendly tiles
                 ============================================================ -->
            <div
                class="flex max-h-[92vh] flex-col md:hidden"
                :style="sheetStyle"
            >
                <!-- Drag handle -->
                <div
                    class="flex justify-center pt-2"
                    @touchstart="onHandleTouchStart"
                    @touchmove="onHandleTouchMove"
                    @touchend="onHandleTouchEnd"
                >
                    <span
                        class="h-1.5 w-10 rounded-full bg-muted"
                        aria-hidden="true"
                    />
                </div>

                <!-- Header / Amount -->
                <div class="flex-shrink-0 px-5 pt-3 pb-5">
                    <div class="flex items-center justify-between">
                        <div
                            :class="[
                                'flex items-center gap-2 rounded-full px-2.5 py-1',
                                accent.soft,
                            ]"
                        >
                            <component
                                :is="accent.icon"
                                :class="['h-3.5 w-3.5', accent.fg]"
                            />
                            <span
                                :class="[
                                    'text-[10px] font-semibold',
                                    accent.fg,
                                ]"
                            >
                                {{ accent.label }}
                            </span>
                        </div>
                        <button
                            @click="close"
                            class="touch-target-min rounded-full p-1.5 text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                            aria-label="Close"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="mt-3 flex items-baseline justify-center gap-1">
                        <span
                            class="text-3xl font-light text-muted-foreground/60"
                            >₱</span
                        >
                        <input
                            ref="amountInput"
                            :value="amount"
                            @input="onAmountInput"
                            @keydown.enter.prevent="handleSubmit"
                            inputmode="decimal"
                            pattern="[0-9]*\.?[0-9]*"
                            placeholder="0"
                            autocomplete="off"
                            class="w-full max-w-65 bg-transparent text-center text-[44px] leading-none font-semibold text-foreground tabular-nums outline-none placeholder:text-muted-foreground/40"
                        />
                    </div>
                    <div
                        class="mt-3 flex flex-wrap items-center justify-center gap-1.5"
                    >
                        <button
                            v-for="n in quickAmounts"
                            :key="n"
                            type="button"
                            @click="applyQuickAmount(n)"
                            class="rounded-full border border-border/60 bg-muted/30 px-2.5 py-1 text-[11px] font-semibold text-muted-foreground transition-colors hover:border-border hover:bg-muted/60 hover:text-foreground active:scale-95"
                        >
                            ₱{{ n >= 1000 ? n / 1000 + 'k' : n }}
                        </button>
                    </div>
                </div>

                <!-- Scroll body -->
                <div
                    class="scrollbar-hide min-h-0 flex-1 overflow-y-auto px-5 pb-3"
                >
                    <p
                        class="mb-2 px-0.5 text-[10px] font-semibold text-muted-foreground"
                    >
                        Category
                    </p>
                    <div class="mb-4 grid grid-cols-4 gap-2">
                        <button
                            v-for="cat in categories"
                            :key="cat.name"
                            type="button"
                            @click="category = cat.name"
                            :class="[
                                'flex flex-col items-center gap-1.5 rounded-2xl border p-2 transition-colors active:scale-95',
                                category === cat.name
                                    ? 'border-primary/40 bg-primary/5'
                                    : 'border-border/40 bg-muted/20 hover:border-border hover:bg-muted/40',
                            ]"
                        >
                            <span
                                :class="[
                                    'flex h-9 w-9 items-center justify-center rounded-xl transition-colors',
                                    category === cat.name
                                        ? cat.color + ' text-white shadow-sm'
                                        : 'bg-muted/60 text-muted-foreground',
                                ]"
                            >
                                <component :is="cat.icon" class="h-4 w-4" />
                            </span>
                            <span
                                :class="[
                                    'w-full truncate text-center text-[10px] font-semibold transition-colors',
                                    category === cat.name
                                        ? 'text-foreground'
                                        : 'text-muted-foreground',
                                ]"
                            >
                                {{ cat.name }}
                            </span>
                        </button>
                    </div>

                    <div v-if="accounts?.length" class="mb-4">
                        <p
                            class="mb-2 px-0.5 text-[10px] font-semibold text-muted-foreground"
                        >
                            Wallet
                        </p>
                        <div
                            class="scrollbar-hide -mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
                        >
                            <button
                                v-for="acc in accounts"
                                :key="acc.id"
                                type="button"
                                @click="accountId = acc.id"
                                :class="[
                                    'flex-shrink-0 rounded-full border px-3.5 py-1.5 text-[11px] font-semibold whitespace-nowrap transition-colors active:scale-95',
                                    accountId === acc.id
                                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                        : 'border-border/60 bg-muted/30 text-foreground hover:border-border hover:bg-muted/50',
                                ]"
                            >
                                {{ acc.name }}
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2">
                        <button
                            @click="showDatePicker = true"
                            class="flex w-full items-center gap-3 rounded-2xl border border-border/60 bg-muted/30 px-3.5 py-2.5 text-left transition-colors hover:border-primary/50 hover:bg-muted/50 active:scale-[0.99]"
                        >
                            <Calendar class="h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="block text-[9px] font-semibold text-muted-foreground/80"
                                    >Date</span
                                >
                                <span
                                    class="text-sm font-semibold text-foreground"
                                >
                                    {{
                                        new Date(date).toLocaleDateString(
                                            'en-US',
                                            {
                                                weekday: 'short',
                                                month: 'short',
                                                day: 'numeric',
                                                year: 'numeric',
                                            },
                                        )
                                    }}
                                </span>
                            </div>
                            <span
                                class="ml-1 shrink-0 rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary"
                            >
                                {{ formatDateLabel(date) }}
                            </span>
                        </button>

                        <label
                            class="flex items-center gap-3 rounded-2xl border border-border/60 bg-muted/30 px-3.5 py-2.5 transition-colors focus-within:border-primary/60 focus-within:bg-muted/50"
                        >
                            <FileText class="h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="block text-[9px] font-semibold text-muted-foreground/80"
                                    >Note</span
                                >
                                <input
                                    v-model="description"
                                    type="text"
                                    placeholder="Optional…"
                                    class="w-full bg-transparent text-sm font-semibold text-foreground outline-none placeholder:text-muted-foreground/50"
                                />
                            </div>
                        </label>
                    </div>

                    <!-- Receipt Section (Mobile) -->
                    <div class="mt-3">
                        <button
                            type="button"
                            @click="showReceiptSection = !showReceiptSection"
                            class="flex w-full items-center gap-2 rounded-2xl border border-border/60 bg-muted/30 px-3.5 py-2.5 transition-colors hover:bg-muted/50"
                        >
                            <Camera class="h-4 w-4 shrink-0 text-primary" />
                            <span
                                class="text-[11px] font-semibold text-foreground"
                            >
                                {{
                                    receiptPreview
                                        ? 'Receipt attached'
                                        : 'Attach Receipt'
                                }}
                            </span>
                            <span
                                v-if="receiptPreview"
                                class="ml-auto flex items-center gap-1.5"
                            >
                                <span
                                    class="h-2 w-2 rounded-full bg-primary"
                                ></span>
                                <span class="text-[10px] font-bold text-primary"
                                    >Photo</span
                                >
                            </span>
                        </button>
                        <div v-if="showReceiptSection" class="mt-2">
                            <ReceiptScanner
                                :receipt-preview="receiptPreview"
                                @captured="handleReceiptCaptured"
                                @clear="handleReceiptClear"
                            />
                        </div>
                    </div>
                </div>

                <!-- Sticky submit -->
                <div
                    class="flex-shrink-0 border-t border-border/40 bg-background px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
                >
                    <button
                        type="button"
                        @click="handleSubmit"
                        :disabled="submitDisabled"
                        class="flex w-full items-center justify-center gap-1.5 rounded-2xl bg-primary py-3.5 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50"
                    >
                        Add {{ accent.verb }}
                        <ChevronRight class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- ============================================================
                 DESKTOP LAYOUT (md+)
                 - Centered card with hero amount banner + form rows
                 - Generous whitespace, header bar, footer with cancel/save
                 ============================================================ -->
            <div class="hidden max-h-[88vh] flex-col md:flex">
                <!-- Header -->
                <div
                    class="flex items-center justify-between border-b border-border/40 px-7 py-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            :class="[
                                'flex h-9 w-9 items-center justify-center rounded-xl',
                                accent.soft,
                            ]"
                        >
                            <component
                                :is="accent.icon"
                                :class="['h-4.5 w-4.5', accent.fg]"
                            />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-foreground">
                                Add {{ accent.verb }}
                            </h2>
                            <p
                                class="text-[11px] font-medium text-muted-foreground"
                            >
                                {{
                                    type === 'income'
                                        ? 'Log money received into one of your wallets'
                                        : 'Log a one-time expense'
                                }}
                            </p>
                        </div>
                    </div>
                    <button
                        @click="close"
                        class="rounded-full p-2 text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                        aria-label="Close"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Hero amount banner -->
                <div class="border-b border-border/40 bg-muted/15 px-7 py-6">
                    <p class="text-[10px] font-semibold text-muted-foreground">
                        {{ accent.label }}
                    </p>
                    <div class="mt-1 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-light text-muted-foreground/60"
                            >₱</span
                        >
                        <input
                            ref="amountInput"
                            :value="amount"
                            @input="onAmountInput"
                            @keydown.enter.prevent="handleSubmit"
                            inputmode="decimal"
                            pattern="[0-9]*\.?[0-9]*"
                            placeholder="0"
                            autocomplete="off"
                            class="w-full bg-transparent text-[48px] leading-none font-semibold text-foreground tabular-nums outline-none placeholder:text-muted-foreground/30"
                        />
                    </div>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <button
                            v-for="n in quickAmounts"
                            :key="n"
                            type="button"
                            @click="applyQuickAmount(n)"
                            class="rounded-full border border-border/60 bg-background/60 px-2.5 py-1 text-[11px] font-semibold text-muted-foreground transition-colors hover:border-border hover:bg-background hover:text-foreground"
                        >
                            ₱{{ n >= 1000 ? n / 1000 + 'k' : n }}
                        </button>
                    </div>
                </div>

                <!-- Body -->
                <div
                    class="scrollbar-hide min-h-0 flex-1 overflow-y-auto px-7 py-5"
                >
                    <p
                        class="mb-2 text-[10px] font-semibold text-muted-foreground"
                    >
                        Category
                    </p>
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="cat in categories"
                            :key="cat.name"
                            type="button"
                            @click="category = cat.name"
                            :class="[
                                'flex flex-col items-center gap-1.5 rounded-xl border p-2.5 transition-colors',
                                category === cat.name
                                    ? 'border-primary/40 bg-primary/5'
                                    : 'border-border/40 bg-background hover:border-border hover:bg-muted/40',
                            ]"
                        >
                            <span
                                :class="[
                                    'flex h-9 w-9 items-center justify-center rounded-xl transition-colors',
                                    category === cat.name
                                        ? cat.color + ' text-white shadow-sm'
                                        : 'bg-muted/60 text-muted-foreground',
                                ]"
                            >
                                <component :is="cat.icon" class="h-4 w-4" />
                            </span>
                            <span
                                :class="[
                                    'w-full truncate text-center text-[10px] font-semibold transition-colors',
                                    category === cat.name
                                        ? 'text-foreground'
                                        : 'text-muted-foreground',
                                ]"
                            >
                                {{ cat.name }}
                            </span>
                        </button>
                    </div>

                    <div v-if="accounts?.length" class="mt-4">
                        <p
                            class="mb-2 text-[10px] font-semibold text-muted-foreground"
                        >
                            Wallet
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="acc in accounts"
                                :key="acc.id"
                                type="button"
                                @click="accountId = acc.id"
                                :class="[
                                    'rounded-full border px-3.5 py-1.5 text-[11px] font-semibold whitespace-nowrap transition-colors',
                                    accountId === acc.id
                                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                        : 'border-border/60 bg-background text-foreground hover:border-border hover:bg-muted/50',
                                ]"
                            >
                                {{ acc.name }}
                            </button>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <label
                            class="flex items-center gap-3 rounded-xl border border-border/60 bg-background px-3.5 py-2.5 transition-colors focus-within:border-primary/60"
                        >
                            <Calendar class="h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="block text-[9px] font-semibold text-muted-foreground/80"
                                    >Date</span
                                >
                                <input
                                    v-model="date"
                                    type="date"
                                    class="w-full bg-transparent text-sm font-semibold text-foreground [color-scheme:light] outline-none dark:[color-scheme:dark]"
                                />
                            </div>
                            <span
                                class="ml-1 shrink-0 rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary"
                            >
                                {{ formatDateLabel(date) }}
                            </span>
                        </label>

                        <label
                            class="flex items-center gap-3 rounded-xl border border-border/60 bg-background px-3.5 py-2.5 transition-colors focus-within:border-primary/60"
                        >
                            <FileText class="h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="block text-[9px] font-semibold text-muted-foreground/80"
                                    >Note</span
                                >
                                <input
                                    v-model="description"
                                    type="text"
                                    placeholder="Optional…"
                                    class="w-full bg-transparent text-sm font-semibold text-foreground outline-none placeholder:text-muted-foreground/50"
                                />
                            </div>
                        </label>
                    </div>

                    <!-- Receipt Section (Desktop) -->
                    <div class="mt-4">
                        <button
                            type="button"
                            @click="showReceiptSection = !showReceiptSection"
                            class="flex w-full items-center gap-2 rounded-xl border border-border/60 bg-background px-3.5 py-2.5 transition-colors hover:bg-muted/50"
                        >
                            <Camera class="h-4 w-4 shrink-0 text-primary" />
                            <span
                                class="text-[11px] font-semibold text-foreground"
                            >
                                {{
                                    receiptPreview
                                        ? 'Receipt attached'
                                        : 'Attach Receipt'
                                }}
                            </span>
                            <span
                                v-if="receiptPreview"
                                class="ml-auto flex items-center gap-1.5"
                            >
                                <span
                                    class="h-2 w-2 rounded-full bg-primary"
                                ></span>
                                <span class="text-[10px] font-bold text-primary"
                                    >Photo</span
                                >
                            </span>
                            <ChevronRight
                                v-else
                                class="ml-auto h-3.5 w-3.5 text-muted-foreground"
                            />
                        </button>
                        <div v-if="showReceiptSection" class="mt-2">
                            <ReceiptScanner
                                :receipt-preview="receiptPreview"
                                @captured="handleReceiptCaptured"
                                @clear="handleReceiptClear"
                            />
                        </div>
                    </div>
                </div>

                <!-- Validation errors -->
                <div
                    v-if="errorList.length"
                    class="border-t border-destructive/20 bg-destructive/5 px-7 py-2.5"
                    role="alert"
                >
                    <p
                        v-for="message in errorList"
                        :key="message"
                        class="text-[11px] font-medium text-destructive"
                    >
                        {{ message }}
                    </p>
                </div>

                <!-- Footer -->
                <div
                    class="flex items-center justify-between gap-3 border-t border-border/40 bg-background px-7 py-4"
                >
                    <p class="text-[11px] text-muted-foreground">
                        <kbd
                            class="mx-1 rounded border border-border bg-muted px-1.5 py-0.5 text-[10px] font-medium"
                            >Enter</kbd
                        >
                        to save
                    </p>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="close"
                            class="rounded-xl border border-border bg-background px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-muted/50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            @click="handleSubmit"
                            :disabled="submitDisabled"
                            class="flex items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50"
                        >
                            Add {{ accent.verb }}
                            <ChevronRight class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </DialogContent>
        <DatePickerSheet v-model:open="showDatePicker" v-model="date" />
    </Dialog>
</template>

<style scoped>
.scrollbar-hide::-webkit-scrollbar {
    display: none;
}
.scrollbar-hide {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
