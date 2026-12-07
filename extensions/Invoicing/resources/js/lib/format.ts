import { computed } from 'vue';
import { formatCents } from '@/packages/ui/src/utils/money';
import { formatDate } from '@/packages/ui/src/utils/time';
import { getCurrentOrganizationId } from '@/utils/useUser';
import { useOrganizationQuery } from '@/utils/useOrganizationQuery';
import type { InvoiceRecipient, InvoiceStatus } from './api';

/**
 * Formatting with the currency, number and date formats of the current organization.
 */
export function useInvoiceFormatting() {
    const { organization } = useOrganizationQuery(getCurrentOrganizationId() ?? '');

    function currencySymbol(currency: string): string {
        try {
            return (
                new Intl.NumberFormat('en', {
                    style: 'currency',
                    currency,
                    currencyDisplay: 'narrowSymbol',
                })
                    .formatToParts(0)
                    .find((part) => part.type === 'currency')?.value ?? currency
            );
        } catch {
            return currency;
        }
    }

    function money(cents: number, currency: string): string {
        return (
            formatCents(
                cents,
                currency,
                organization.value?.currency_format ?? 'symbol-before',
                currencySymbol(currency),
                organization.value?.number_format
            ) ?? `${(cents / 100).toFixed(2)} ${currency}`
        );
    }

    function date(value: string | null | undefined): string {
        if (!value) {
            return '–';
        }
        return formatDate(value, organization.value?.date_format);
    }

    const organizationCurrency = computed(() => organization.value?.currency ?? 'EUR');

    return { money, date, currencySymbol, organizationCurrency, organization };
}

/**
 * Hundredths of a percent (2000) to a display string ("20%", "7.5%").
 */
export function formatPercent(hundredths: number): string {
    return `${parseFloat((hundredths / 100).toFixed(2))}%`;
}

/**
 * Hundredths of a percent to the number shown in an input (2000 → 20).
 */
export function percentToInput(hundredths: number | null | undefined): number | null {
    if (hundredths === null || hundredths === undefined) {
        return null;
    }
    return hundredths / 100;
}

/**
 * Number from an input to hundredths of a percent (20 → 2000).
 */
export function inputToPercent(value: number | string | null | undefined): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const number = typeof value === 'number' ? value : parseFloat(String(value).replace(',', '.'));
    if (Number.isNaN(number)) {
        return null;
    }
    return Math.max(0, Math.round(number * 100));
}

/**
 * Cents to the number shown in an input (12050 → 120.5).
 */
export function centsToInput(cents: number | null | undefined): number | null {
    if (cents === null || cents === undefined) {
        return null;
    }
    return cents / 100;
}

/**
 * Number from an input to cents (120.5 → 12050).
 */
export function inputToCents(value: number | string | null | undefined): number {
    if (value === null || value === undefined || value === '') {
        return 0;
    }
    const number = typeof value === 'number' ? value : parseFloat(String(value).replace(',', '.'));
    if (Number.isNaN(number)) {
        return 0;
    }
    return Math.max(0, Math.round(number * 100));
}

/**
 * Seconds as hours and minutes ("32:00").
 */
export function formatHoursMinutes(seconds: number): string {
    const minutes = Math.round(seconds / 60);
    const hours = Math.floor(minutes / 60);
    return `${hours}:${String(minutes % 60).padStart(2, '0')}`;
}

/**
 * Line total in cents, rounded half up like the server (InvoiceCalculator).
 */
export function lineTotal(unitPrice: number, quantity: number): number {
    return Math.round(unitPrice * quantity);
}

export interface InvoiceTotals {
    subtotal: number;
    discountTotal: number;
    net: number;
    taxTotal: number;
    total: number;
}

/**
 * Preview of the totals while editing; the server calculates the stored totals.
 */
export function calculateTotals(
    lines: { unit_price: number; quantity: number }[],
    discountType: 'percentage' | 'fixed',
    discountAmount: number,
    taxRate: number,
    reverseCharge: boolean
): InvoiceTotals {
    const subtotal = lines.reduce(
        (sum, line) => sum + lineTotal(line.unit_price, line.quantity),
        0
    );
    const discountTotal = Math.min(
        subtotal,
        discountType === 'percentage'
            ? Math.round((subtotal * discountAmount) / 10000)
            : discountAmount
    );
    const net = subtotal - discountTotal;
    const taxTotal = reverseCharge ? 0 : Math.round((net * taxRate) / 10000);
    return { subtotal, discountTotal, net, taxTotal, total: net + taxTotal };
}

export const statusLabels: Record<InvoiceStatus, string> = {
    draft: 'Draft',
    sent: 'Sent',
    paid: 'Paid',
    cancelled: 'Cancelled',
};

/**
 * Allowed status transitions (same as the server).
 */
export const statusTransitions: Record<InvoiceStatus, InvoiceStatus[]> = {
    draft: ['sent', 'paid', 'cancelled'],
    sent: ['paid', 'cancelled'],
    paid: ['sent'],
    cancelled: [],
};

/**
 * Today as Y-m-d in the local time of the browser.
 */
export function today(): string {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

export function addDays(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const result = new Date(year!, month! - 1, day! + days);
    return `${result.getFullYear()}-${String(result.getMonth() + 1).padStart(2, '0')}-${String(result.getDate()).padStart(2, '0')}`;
}

/**
 * Reads a file as data URI (used for logos).
 */
export function readFileAsDataUri(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(file);
    });
}

/** Whether the recipient has an invoice template value of its own */
export function recipientHasTemplate(recipient: InvoiceRecipient): boolean {
    return (
        recipient.currency_default !== null ||
        recipient.due_days_default !== null ||
        recipient.tax_rate_default !== null ||
        recipient.payment_iban_default !== null ||
        recipient.payment_terms_default !== null ||
        recipient.notes_default !== null ||
        recipient.footer_default !== null ||
        recipient.layout_default !== null ||
        recipient.reference_format !== null ||
        recipient.logo_url !== null
    );
}
