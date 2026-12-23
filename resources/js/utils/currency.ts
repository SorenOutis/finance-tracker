export interface CurrencyConfig {
    code: string;
    symbol: string;
    decimals: number;
}

const SYMBOLS: Record<string, string> = {
    PHP: '₱',
    USD: '$',
    EUR: '€',
    JPY: '¥',
    GBP: '£',
    AUD: 'A$',
    CAD: 'C$',
    SGD: 'S$',
    HKD: 'HK$',
    NZD: 'NZ$',
    CNY: '¥',
    KRW: '₩',
    INR: '₹',
    MYR: 'RM',
    THB: '฿',
    IDR: 'Rp',
    VND: '₫',
    AED: 'د.إ',
    SAR: '﷼',
    CHF: 'CHF ',
};

const ZERO_DECIMAL = ['JPY', 'KRW', 'VND'];

let activeCurrency: CurrencyConfig = {
    code: 'PHP',
    symbol: '₱',
    decimals: 2,
};

export function setCurrencyConfig(
    config?: Partial<CurrencyConfig> | null,
): void {
    if (!config?.code) return;
    const code = String(config.code).toUpperCase();
    activeCurrency = {
        code,
        symbol: config.symbol || SYMBOLS[code] || `${code} `,
        decimals: config.decimals ?? (ZERO_DECIMAL.includes(code) ? 0 : 2),
    };
}

export function getCurrencyConfig(): CurrencyConfig {
    return activeCurrency;
}

export function currencySymbol(code?: string | null): string {
    if (!code) return activeCurrency.symbol;
    const upper = code.toUpperCase();
    return SYMBOLS[upper] || `${upper} `;
}

/**
 * Formats a number with the active base currency, or with a specific currency.
 * @param amount - The numeric amount to format
 * @param currencyCode - Optional ISO currency code to format in
 * @returns Formatted string (e.g., "₱1,234.56" or "$1,234.56")
 */
export function formatCurrency(
    amount: number | string | null,
    currencyCode?: string | null,
): string {
    const num =
        typeof amount === 'string' ? parseFloat(amount) : Number(amount);

    if (amount === null || amount === undefined || isNaN(num)) {
        const fallbackSymbol = currencyCode
            ? currencySymbol(currencyCode)
            : activeCurrency.symbol;
        const fallbackDecimals = currencyCode
            ? ZERO_DECIMAL.includes(currencyCode.toUpperCase())
                ? 0
                : 2
            : activeCurrency.decimals;
        return `${fallbackSymbol}${(0).toFixed(fallbackDecimals)}`;
    }

    const symbol = currencyCode
        ? currencySymbol(currencyCode)
        : activeCurrency.symbol;
    const decimals = currencyCode
        ? ZERO_DECIMAL.includes(currencyCode.toUpperCase())
            ? 0
            : 2
        : activeCurrency.decimals;

    return `${symbol}${num.toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',')}`;
}

/**
 * Formats a number as currency using a specific account currency.
 */
export function formatMoney(
    amount: number | string | null,
    currencyCode: string,
): string {
    return formatCurrency(amount, currencyCode);
}

/**
 * Formats a number as currency without symbol
 * @param amount - The numeric amount to format
 * @returns Formatted string (e.g., "1,234.56")
 */
export function formatCurrencyAmount(amount: number | string): string {
    const num = typeof amount === 'string' ? parseFloat(amount) : amount;

    if (isNaN(num)) {
        return '0.00';
    }

    return num.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}
