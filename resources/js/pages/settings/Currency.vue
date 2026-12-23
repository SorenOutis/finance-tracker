<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Coins,
    Info,
} from 'lucide-vue-next';
import { computed } from 'vue';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface SupportedCurrency {
    value: string;
    label: string;
    symbol: string;
    decimals: number;
}

interface RateInfo {
    rate: number | null;
    fetched_at: string | null;
    updated_at: string | null;
}

interface Props {
    baseCurrency: string;
    minimumCashBuffer: number;
    supported: SupportedCurrency[];
    usedCurrencies: string[];
    rates: Record<string, RateInfo>;
}

const props = defineProps<Props>();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings' },
    { title: 'Currency', href: '/settings/currency' },
];
const { addToast } = useToast();

const initialRates: Record<string, string | number> = {};
for (const code of props.usedCurrencies) {
    const rate = props.rates[code]?.rate;
    initialRates[code] = rate !== null && rate !== undefined ? rate : '';
}

const form = useForm({
    base_currency: props.baseCurrency,
    minimum_cash_buffer: props.minimumCashBuffer,
    rates: initialRates,
});

const foreignCurrencies = computed(() =>
    props.usedCurrencies.filter(
        (code) => code !== form.base_currency.toUpperCase(),
    ),
);

const currencyMeta = (code: string) =>
    props.supported.find((item) => item.value === code) ?? {
        value: code,
        label: code,
        symbol: code,
        decimals: 2,
    };

const save = () => {
    form.patch('/settings/currency', {
        preserveScroll: true,
        onSuccess: () => {
            addToast({
                type: 'success',
                title: 'Currency settings saved',
                message: 'Totals and reports are now recalculated.',
            });
        },
    });
};

const formatRateTime = (iso?: string | null) => {
    if (!iso) return 'No timestamp yet';
    return new Date(iso).toLocaleString();
};
</script>

<template>
    <Head title="Currency settings" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full flex-1 flex-col gap-4 p-3 pb-28 sm:p-8 md:gap-6 md:pb-8"
        >
            <div class="flex items-center gap-3">
                <Link
                    href="/settings"
                    class="rounded-xl border border-border/60 bg-card p-2 text-muted-foreground transition-colors hover:border-primary/40 hover:text-primary"
                    aria-label="Back to settings"
                >
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-primary/8 p-2">
                        <Coins class="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <h1
                            class="font-display text-2xl font-semibold text-foreground sm:text-3xl"
                        >
                            Currency
                        </h1>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Base currency, exchange rates, and preferred cash
                            buffer
                        </p>
                    </div>
                </div>
            </div>

            <form
                class="surface-card max-w-2xl space-y-5 p-4 sm:rounded-[20px] sm:p-6"
                @submit.prevent="save"
            >
                <div>
                    <label
                        for="base-currency"
                        class="block text-[11px] font-bold text-foreground"
                    >
                        Base currency
                    </label>
                    <select
                        id="base-currency"
                        v-model="form.base_currency"
                        class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                    >
                        <option
                            v-for="currency in supported"
                            :key="currency.value"
                            :value="currency.value"
                        >
                            {{ currency.value }} · {{ currency.label }} ({{
                                currency.symbol
                            }})
                        </option>
                    </select>
                    <p
                        v-if="form.errors.base_currency"
                        class="mt-1 text-[10px] text-fin-loss"
                    >
                        {{ form.errors.base_currency }}
                    </p>
                    <p
                        class="mt-1.5 text-[10px] leading-relaxed text-muted-foreground"
                    >
                        All reports, totals, and insights are shown in this
                        currency. Balances in other currencies are converted
                        using the rates below.
                    </p>
                </div>

                <div>
                    <label
                        for="cash-buffer-settings"
                        class="block text-[11px] font-bold text-foreground"
                    >
                        Preferred minimum cash buffer
                    </label>
                    <input
                        id="cash-buffer-settings"
                        v-model="form.minimum_cash_buffer"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.minimum_cash_buffer"
                        class="mt-1 text-[10px] text-fin-loss"
                    >
                        {{ form.errors.minimum_cash_buffer }}
                    </p>
                    <p
                        class="mt-1.5 text-[10px] leading-relaxed text-muted-foreground"
                    >
                        Payday Intelligence reserves this amount when it
                        calculates safe-to-spend.
                    </p>
                </div>

                <div class="border-t border-border/40 pt-4">
                    <div class="mb-2 flex items-center gap-2">
                        <h2
                            class="font-display text-sm font-bold text-foreground"
                        >
                            Exchange rates
                        </h2>
                        <span
                            class="rounded-full bg-muted/50 px-2 py-0.5 text-[9px] font-semibold text-muted-foreground"
                        >
                            Manual rates
                        </span>
                    </div>
                    <p
                        class="mb-3 flex items-start gap-1.5 text-[10px] leading-relaxed text-muted-foreground"
                    >
                        <Info
                            class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary"
                        />
                        Each rate is how many units of {{ form.base_currency }}
                        equal 1 unit of the foreign currency. Example: if 1 USD
                        = 58 PHP, enter 58. Accounts without a rate are excluded
                        from converted totals instead of being guessed.
                    </p>

                    <div v-if="foreignCurrencies.length" class="space-y-3">
                        <div
                            v-for="code in foreignCurrencies"
                            :key="code"
                            class="rounded-xl border border-border/40 bg-muted/20 p-3"
                        >
                            <div
                                class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between"
                            >
                                <div>
                                    <p
                                        class="text-[11px] font-bold text-foreground"
                                    >
                                        {{ code }} ·
                                        {{ currencyMeta(code).label }}
                                    </p>
                                    <p class="text-[9px] text-muted-foreground">
                                        1 {{ code }} = ?
                                        {{ form.base_currency }}
                                        <template
                                            v-if="rates[code]?.updated_at"
                                        >
                                            · updated
                                            {{
                                                formatRateTime(
                                                    rates[code].updated_at,
                                                )
                                            }}
                                        </template>
                                    </p>
                                </div>
                                <div class="w-full sm:w-44">
                                    <label
                                        :for="`rate-${code}`"
                                        class="block text-[9px] font-bold text-muted-foreground"
                                    >
                                        Rate ({{ form.base_currency }} per
                                        {{ code }})
                                    </label>
                                    <input
                                        :id="`rate-${code}`"
                                        v-model="form.rates[code]"
                                        type="number"
                                        min="0"
                                        step="0.00000001"
                                        class="mt-1 w-full rounded-xl border border-border/70 bg-background px-3 py-2 text-xs text-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none"
                                    />
                                    <p
                                        v-if="form.errors[`rates.${code}`]"
                                        class="mt-1 text-[10px] text-fin-loss"
                                    >
                                        {{ form.errors[`rates.${code}`] }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        v-else
                        class="rounded-xl border border-dashed border-border/60 p-3 text-[10px] text-muted-foreground"
                    >
                        <p class="flex items-center gap-1.5">
                            <CheckCircle2 class="h-3.5 w-3.5 text-fin-gain" />
                            All your wallets use {{ form.base_currency }}. No
                            exchange rates are needed right now.
                        </p>
                        <p class="mt-1">
                            If you add a wallet in another currency, its rate
                            will appear here.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-50"
                    >
                        <CheckCircle2 class="h-3.5 w-3.5" />
                        Save currency settings
                    </button>
                    <span
                        v-if="form.recentlySuccessful"
                        class="text-[10px] font-semibold text-fin-gain"
                        >Saved</span
                    >
                </div>
            </form>

            <div
                class="flex max-w-2xl items-start gap-2 rounded-2xl border border-border/50 bg-card p-3 text-[10px] leading-relaxed text-muted-foreground"
            >
                <AlertTriangle
                    class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary"
                />
                <span>
                    When no rate is set for a currency, totals clearly exclude
                    those balances and transactions. The app never assumes an
                    exchange rate.
                </span>
            </div>
        </div>
    </AppLayout>
</template>
