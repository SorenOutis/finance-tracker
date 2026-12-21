/**
 * Parses a date-only value without timezone drift.
 * Accepts "YYYY-MM-DD" and ISO datetime strings (e.g. "2027-06-30T00:00:00.000000Z")
 * and returns a Date at local midnight for that calendar day.
 */
export function parseDateOnly(value: string | null | undefined): Date {
    if (!value) {
        return new Date(NaN);
    }

    const [datePart] = value.split(/[T ]/);
    const [year, month, day] = datePart.split('-').map(Number);

    if (!year || !month || !day) {
        return new Date(value);
    }

    return new Date(year, month - 1, day);
}

/** Converts a date or ISO datetime string into the "YYYY-MM-DD" value a date input expects. */
export function toDateInputValue(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const [datePart] = value.split(/[T ]/);
    return /^\d{4}-\d{2}-\d{2}$/.test(datePart) ? datePart : '';
}

/** Formats a date-only value for display, e.g. "Jun 30, 2027". */
export function formatDateOnly(
    value: string | null | undefined,
    options: Intl.DateTimeFormatOptions = {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    },
): string {
    const date = parseDateOnly(value);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleDateString('en-US', options);
}
