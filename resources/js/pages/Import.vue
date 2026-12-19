<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Upload,
    CheckCheck,
    ArrowLeft,
    Download,
    AlertCircle,
} from 'lucide-vue-next';
import { ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Import', href: '/import' }];

// Read CSRF token from meta tag (standard Laravel approach)
const csrfToken =
    document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content') || '';

const steps = ['Upload', 'Map Columns', 'Confirm'];
const currentStep = ref(1);
const file = ref<File | null>(null);
const hasHeader = ref(true);

const mapping = ref({
    date: '',
    amount: '',
    description: '',
    category: '',
});

const previewData = ref<{
    headers: string[];
    sample: any[];
    total: number;
} | null>(null);

const importResult = ref<{
    imported: number;
    errors: string[];
    total: number;
} | null>(null);

const columns = ref<string[]>([]);
const isUploading = ref(false);
const isImporting = ref(false);
const errorMsg = ref('');

const detectColumn = (field: string) => {
    for (const col of columns.value) {
        const lower = col.toLowerCase();
        if (
            field === 'date' &&
            (lower.includes('date') ||
                lower.includes('time') ||
                lower.includes('day'))
        )
            return col;
        if (
            field === 'amount' &&
            (lower.includes('amount') ||
                lower.includes('price') ||
                lower.includes('cost') ||
                lower.includes('value') ||
                lower.includes('sum'))
        )
            return col;
        if (
            field === 'description' &&
            (lower.includes('desc') ||
                lower.includes('note') ||
                lower.includes('detail') ||
                lower.includes('name') ||
                lower.includes('memo'))
        )
            return col;
        if (
            field === 'category' &&
            (lower.includes('categ') ||
                lower.includes('type') ||
                lower.includes('class'))
        )
            return col;
    }
    return '';
};

const handleFileSelect = async (e: Event) => {
    const input = e.target as HTMLInputElement;
    if (!input.files?.length) return;

    file.value = input.files[0];
    isUploading.value = true;
    errorMsg.value = '';

    const formData = new FormData();
    formData.append('file', file.value);
    formData.append('has_header', hasHeader.value ? '1' : '0');

    try {
        const resp = await fetch('/import/preview', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        });

        if (!resp.ok) {
            errorMsg.value = 'Failed to parse file. Please check the format.';
            isUploading.value = false;
            return;
        }

        const data = await resp.json();
        previewData.value = data;
        columns.value = data.headers || [];

        // Auto-detect column mappings
        mapping.value.date = detectColumn('date');
        mapping.value.amount = detectColumn('amount');
        mapping.value.description = detectColumn('description');
        mapping.value.category = detectColumn('category');

        currentStep.value = 2;
    } catch {
        errorMsg.value = 'Could not read file. Try a different format.';
    }

    isUploading.value = false;
};

const handleImport = async () => {
    if (!file.value) return;
    isImporting.value = true;
    errorMsg.value = '';

    const formData = new FormData();
    formData.append('mapping[date]', mapping.value.date);
    formData.append('mapping[amount]', mapping.value.amount);
    formData.append('mapping[description]', mapping.value.description);
    formData.append('mapping[category]', mapping.value.category);
    formData.append('has_header', hasHeader.value ? '1' : '0');

    try {
        const resp = await fetch('/import/process', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData,
        });

        if (!resp.ok) {
            errorMsg.value = 'Import failed. Please try again.';
            isImporting.value = false;
            return;
        }

        importResult.value = await resp.json();
        currentStep.value = 3;
    } catch {
        errorMsg.value = 'Import failed. Please try again.';
    }

    isImporting.value = false;
};

const resetImport = () => {
    currentStep.value = 1;
    file.value = null;
    previewData.value = null;
    importResult.value = null;
    mapping.value = { date: '', amount: '', description: '', category: '' };
};
</script>

<template>
    <Head title="Import Data" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4 pb-24 sm:p-8 md:gap-6 md:pb-8"
        >
            <!-- Header -->
            <div
                class="animate-fade-up stagger-1 relative overflow-hidden rounded-[24px] border border-border/50 bg-card p-4 sm:p-5"
            >
                <div
                    class="pointer-events-none absolute -top-12 -right-12 h-32 w-32 rounded-full bg-primary/5 blur-2xl"
                ></div>
                <div class="relative">
                    <div class="mb-1 flex items-center gap-2">
                        <div class="rounded-lg bg-primary/10 p-1 text-primary">
                            <Download class="h-3.5 w-3.5" />
                        </div>
                        <span
                            class="text-[10px] font-bold tracking-widest text-muted-foreground/80 uppercase"
                            >Data Import</span
                        >
                    </div>
                    <h1
                        class="font-display text-xl font-semibold tracking-tight sm:text-2xl"
                    >
                        Import <span class="text-primary">Transactions</span>
                    </h1>
                    <p
                        class="mt-1 text-[11px] font-medium text-muted-foreground sm:text-xs"
                    >
                        Import from CSV, OFX, or bank/GCash/Maya exports
                    </p>
                </div>
            </div>

            <!-- Step Progress -->
            <div class="animate-fade-up stagger-2 flex items-center gap-2">
                <div
                    v-for="(step, i) in steps"
                    :key="step"
                    class="flex flex-1 items-center gap-2"
                >
                    <div
                        class="flex h-7 w-7 items-center justify-center rounded-full text-[9px] font-bold transition-colors"
                        :class="
                            i + 1 <= currentStep
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted/30 text-muted-foreground'
                        "
                    >
                        {{ i + 1 }}
                    </div>
                    <span
                        class="hidden text-[9px] font-semibold sm:block"
                        :class="
                            i + 1 === currentStep
                                ? 'text-foreground'
                                : 'text-muted-foreground'
                        "
                        >{{ step }}</span
                    >
                    <div
                        v-if="i < steps.length - 1"
                        class="h-0.5 flex-1 rounded-full"
                        :class="
                            i + 1 < currentStep ? 'bg-primary' : 'bg-muted/20'
                        "
                    ></div>
                </div>
            </div>

            <!-- Step 1: Upload -->
            <div
                v-if="currentStep === 1"
                class="surface-card animate-fade-up stagger-3 p-6"
            >
                <div class="py-8 text-center">
                    <div
                        class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl border-2 border-dashed border-primary/30 bg-primary/10"
                    >
                        <Upload class="h-6 w-6 text-primary" />
                    </div>
                    <h3 class="mb-1 text-sm font-bold">Upload your file</h3>
                    <p
                        class="mx-auto mb-4 max-w-xs text-[10px] text-muted-foreground"
                    >
                        CSV, OFX, QFX — or export from GCash, Maya, PayPal, or
                        your bank
                    </p>

                    <label
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-[10px] font-bold text-primary-foreground shadow-lg transition-colors hover:bg-primary/90"
                    >
                        <Upload class="h-3.5 w-3.5" /> Choose File
                        <input
                            type="file"
                            accept=".csv,.txt,.ofx,.qfx"
                            @change="handleFileSelect"
                            class="hidden"
                        />
                    </label>

                    <div
                        v-if="isUploading"
                        class="mt-4 flex items-center justify-center gap-2"
                    >
                        <div
                            class="h-4 w-4 animate-spin rounded-full border-2 border-primary/30 border-t-primary"
                        ></div>
                        <span class="text-[10px] text-muted-foreground"
                            >Parsing file...</span
                        >
                    </div>

                    <div
                        v-if="errorMsg"
                        class="mx-auto mt-4 flex max-w-xs items-center justify-center gap-2 rounded-xl border border-destructive/20 bg-destructive/10 p-2.5 text-[10px] font-medium text-destructive"
                    >
                        <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                        {{ errorMsg }}
                    </div>

                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <span
                            class="rounded-full bg-muted/30 px-2 py-1 text-[9px] text-muted-foreground"
                            >GCash CSV</span
                        >
                        <span
                            class="rounded-full bg-muted/30 px-2 py-1 text-[9px] text-muted-foreground"
                            >Maya CSV</span
                        >
                        <span
                            class="rounded-full bg-muted/30 px-2 py-1 text-[9px] text-muted-foreground"
                            >Bank OFX</span
                        >
                        <span
                            class="rounded-full bg-muted/30 px-2 py-1 text-[9px] text-muted-foreground"
                            >PayPal CSV</span
                        >
                    </div>

                    <div class="mt-4 flex items-center justify-center gap-2">
                        <label class="flex cursor-pointer items-center gap-1.5">
                            <input
                                type="checkbox"
                                v-model="hasHeader"
                                class="rounded border-border/40 text-primary"
                            />
                            <span class="text-[10px] text-muted-foreground"
                                >File has header row</span
                            >
                        </label>
                    </div>
                </div>
            </div>

            <!-- Step 2: Map Columns -->
            <div
                v-if="currentStep === 2 && previewData"
                class="surface-card animate-fade-up stagger-3 p-5"
            >
                <p class="mb-3 text-[10px] font-semibold text-muted-foreground">
                    Map your file columns to tracker fields
                </p>

                <div
                    v-if="errorMsg"
                    class="mb-3 flex items-center gap-2 rounded-xl border border-destructive/20 bg-destructive/10 p-2.5 text-[10px] font-medium text-destructive"
                >
                    <AlertCircle class="h-3.5 w-3.5 shrink-0" /> {{ errorMsg }}
                </div>

                <div class="mb-4 space-y-2.5">
                    <div
                        v-for="field in [
                            'date',
                            'amount',
                            'description',
                            'category',
                        ]"
                        :key="field"
                        class="flex items-center gap-3 rounded-xl border border-border/20 bg-muted/20 p-2.5"
                    >
                        <span
                            class="w-20 shrink-0 text-[10px] font-bold capitalize"
                            >{{ field }}</span
                        >
                        <select
                            v-model="mapping[field as keyof typeof mapping]"
                            class="flex-1 rounded-lg border border-border/30 bg-background px-2.5 py-1.5 text-[10px] outline-none focus:border-primary/40"
                        >
                            <option value="">— Skip —</option>
                            <option
                                v-for="col in columns"
                                :key="col"
                                :value="col"
                            >
                                {{
                                    hasHeader
                                        ? col
                                        : `Column ${Number(col) + 1}`
                                }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Preview Table -->
                <div
                    class="mb-4 overflow-x-auto rounded-xl border border-border/20"
                >
                    <table class="w-full text-[10px]">
                        <thead>
                            <tr class="bg-muted/30">
                                <th
                                    class="px-3 py-1.5 text-left font-semibold text-muted-foreground"
                                >
                                    #
                                </th>
                                <th
                                    v-for="col in columns"
                                    :key="col"
                                    class="px-3 py-1.5 text-left font-semibold text-muted-foreground"
                                >
                                    {{
                                        hasHeader
                                            ? col
                                            : `Column ${Number(col) + 1}`
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(row, i) in previewData.sample"
                                :key="i"
                                class="border-t border-border/10"
                            >
                                <td class="px-3 py-1.5 text-muted-foreground">
                                    {{ i + 1 }}
                                </td>
                                <td
                                    v-for="col in columns"
                                    :key="col"
                                    class="px-3 py-1.5"
                                >
                                    {{ row[col] || '-' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="mb-4 text-[9px] text-muted-foreground">
                    Showing {{ previewData.sample.length }} of
                    {{ previewData.total }} rows
                </p>

                <div class="flex items-center justify-between">
                    <button
                        @click="currentStep = 1"
                        class="rounded-lg border border-border/30 px-3 py-1.5 text-[10px] font-semibold transition-colors hover:bg-muted/40"
                    >
                        <ArrowLeft class="inline h-3 w-3" /> Back
                    </button>
                    <button
                        @click="handleImport"
                        :disabled="
                            isImporting || !mapping.date || !mapping.amount
                        "
                        class="rounded-lg bg-primary px-4 py-1.5 text-[10px] font-bold text-primary-foreground transition-colors hover:bg-primary/90 disabled:opacity-50"
                    >
                        {{ isImporting ? 'Importing...' : 'Import Data →' }}
                    </button>
                </div>
            </div>

            <!-- Step 3: Confirm -->
            <div
                v-if="currentStep === 3 && importResult"
                class="animate-fade-up stagger-3"
            >
                <div class="surface-card p-6">
                    <div class="py-6 text-center">
                        <div
                            class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl border border-primary/20 bg-primary/10"
                        >
                            <CheckCheck class="h-6 w-6 text-primary" />
                        </div>
                        <h3 class="mb-1 text-base font-bold">
                            Import Complete
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            {{ importResult.imported }} of
                            {{ importResult.total }} transactions imported
                        </p>
                    </div>
                    <div class="mb-4 grid grid-cols-3 gap-3">
                        <div class="rounded-xl bg-muted/20 p-3 text-center">
                            <p class="text-lg font-bold text-primary">
                                {{ importResult.imported }}
                            </p>
                            <p class="text-[9px] text-muted-foreground">
                                Imported
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/20 p-3 text-center">
                            <p class="text-lg font-bold">
                                {{ importResult.total }}
                            </p>
                            <p class="text-[9px] text-muted-foreground">
                                Total
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/20 p-3 text-center">
                            <p
                                class="text-lg font-bold"
                                :class="
                                    importResult.errors.length > 0
                                        ? 'text-destructive'
                                        : 'text-primary'
                                "
                            >
                                {{ importResult.errors.length }}
                            </p>
                            <p class="text-[9px] text-muted-foreground">
                                Errors
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="importResult.errors.length"
                        class="mb-4 rounded-xl border border-destructive/10 bg-destructive/5 p-3"
                    >
                        <p class="mb-1 text-[9px] font-bold text-destructive">
                            Errors
                        </p>
                        <p
                            v-for="(err, i) in importResult.errors"
                            :key="i"
                            class="text-[9px] text-destructive/80"
                        >
                            {{ err }}
                        </p>
                    </div>
                    <div class="flex justify-center gap-3">
                        <button
                            @click="resetImport"
                            class="rounded-lg border border-border/30 px-4 py-2 text-[10px] font-semibold transition-colors hover:bg-muted/40"
                        >
                            Import Another
                        </button>
                        <a
                            href="/dashboard"
                            class="rounded-lg bg-primary px-4 py-2 text-[10px] font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                            >Go to Dashboard</a
                        >
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
