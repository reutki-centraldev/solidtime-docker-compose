/**
 * Typed access to the API of the Invoicing module.
 *
 * The generated core client (`openapi.json.client.ts`) only knows the published contract; the module returns
 * additional fields (totals, templates, layouts) and has endpoints the core client does not list
 * (`billable-time`). The module therefore uses the axios instance of the core client (same base URL and
 * authentication) with its own types instead of changing the generated file.
 */
import { api } from '@/packages/api/src';

export type InvoiceStatus = 'draft' | 'sent' | 'paid' | 'cancelled';
export type InvoiceDiscountType = 'percentage' | 'fixed';
export type InvoiceLayout = 'classic' | 'compact';
export type InvoiceTimeGrouping = 'project' | 'project_task' | 'member' | 'time_entry';

export interface PaginatedResponse<T> {
    data: T[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface InvoiceRecipientTemplate {
    currency_default: string | null;
    due_days_default: number | null;
    tax_rate_default: number | null;
    payment_iban_default: string | null;
    payment_terms_default: string | null;
    notes_default: string | null;
    footer_default: string | null;
    layout_default: InvoiceLayout | null;
    reference_format: string | null;
}

export interface InvoiceRecipientDetails {
    name: string;
    vatin: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    address_line_3: string | null;
    address_post_code: string | null;
    address_city: string | null;
    address_country: string | null;
    phone: string | null;
    email: string | null;
    client_id: string | null;
}

export interface InvoiceRecipient extends InvoiceRecipientDetails, InvoiceRecipientTemplate {
    id: string;
    organization_id: string;
    is_archived: boolean;
    archived_at: string | null;
    invoices_count: number;
    has_non_draft_invoices: boolean;
    logo_url: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export type InvoiceRecipientBody = Partial<InvoiceRecipientDetails & InvoiceRecipientTemplate> & {
    name: string;
    is_archived?: boolean;
    /** Base64 image (data URI); null removes the logo; omitted keeps it */
    logo?: string | null;
};

export interface InvoiceSettings {
    organization_id: string;
    seller_name: string | null;
    seller_vatin: string | null;
    seller_address_line_1: string | null;
    seller_address_line_2: string | null;
    seller_address_line_3: string | null;
    seller_address_post_code: string | null;
    seller_address_city: string | null;
    seller_address_country: string | null;
    seller_phone: string | null;
    seller_email: string | null;
    footer_default: string | null;
    notes_default: string | null;
    tax_rate_default: number | null;
    e_invoicing_enabled: boolean;
    logo_url: string | null;
    payment_iban_default: string | null;
    payment_terms_default: string | null;
    due_days_default: number | null;
    reference_format: string;
    next_reference: string;
    layout_default: InvoiceLayout | null;
}

export type InvoiceSettingsBody = Partial<
    Omit<InvoiceSettings, 'organization_id' | 'logo_url' | 'next_reference'>
> & { logo?: string | null };

export interface InvoiceIndexEntry {
    id: string;
    organization_id: string;
    invoice_recipient_id: string;
    reference: string;
    seller_name: string;
    recipient: string;
    status: InvoiceStatus;
    status_label: string;
    date: string;
    due_at: string | null;
    paid_date: string | null;
    currency: string;
    subtotal: number;
    total: number;
    created_at: string | null;
    updated_at: string | null;
}

export interface InvoiceEntry {
    id: string;
    invoice_id: string;
    name: string;
    description: string | null;
    unit_price: number;
    quantity: number;
    order_index: number;
    line_total: number;
    project_id: string | null;
    task_id: string | null;
    time_entry_ids: string[];
}

export interface InvoiceSellerFields {
    seller_name: string;
    seller_vatin: string | null;
    seller_address_line_1: string | null;
    seller_address_line_2: string | null;
    seller_address_line_3: string | null;
    seller_address_post_code: string | null;
    seller_address_city: string | null;
    seller_address_country: string | null;
    seller_phone: string | null;
    seller_email: string | null;
}

export interface DetailedInvoice extends InvoiceSellerFields {
    id: string;
    organization_id: string;
    invoice_recipient_id: string;
    reference: string;
    seller_logo_url: string | null;
    recipient: InvoiceRecipient;
    paid_date: string | null;
    due_at: string | null;
    discount_type: InvoiceDiscountType;
    discount_amount: number;
    tax_rate: number;
    payment_iban: string | null;
    status: InvoiceStatus;
    status_label: string;
    currency: string;
    date: string;
    footer: string | null;
    notes: string | null;
    payment_terms: string | null;
    is_eu_reverse_charge: boolean;
    layout: InvoiceLayout;
    billing_period_start: string | null;
    billing_period_end: string | null;
    subtotal: number;
    discount_total: number;
    tax_total: number;
    total: number;
    sent_at: string | null;
    created_at: string | null;
    updated_at: string | null;
    entries: InvoiceEntry[];
}

export interface InvoiceEntryBody {
    id?: string | null;
    name: string;
    description?: string | null;
    unit_price: number;
    quantity: number;
    project_id?: string | null;
    task_id?: string | null;
    time_entry_ids?: string[];
}

export type InvoiceBody = Partial<InvoiceSellerFields> & {
    invoice_recipient_id?: string;
    date?: string;
    due_at?: string | null;
    paid_date?: string | null;
    reference?: string | null;
    currency?: string;
    payment_iban?: string | null;
    tax_rate?: number;
    discount_type?: InvoiceDiscountType;
    discount_amount?: number;
    footer?: string | null;
    notes?: string | null;
    payment_terms?: string | null;
    is_eu_reverse_charge?: boolean;
    layout?: InvoiceLayout;
    billing_period_start?: string | null;
    billing_period_end?: string | null;
    seller_logo?: string | null;
    status?: InvoiceStatus;
    entries?: InvoiceEntryBody[];
};

export interface BillableTimeLine {
    name: string;
    description: string | null;
    unit_price: number;
    quantity: number;
    project_id: string | null;
    task_id: string | null;
    time_entry_ids: string[];
    seconds: number;
}

export interface BillableTimeWarning {
    key: string;
    message: string;
    time_entry_ids: string[];
}

export interface BillableTime {
    entries: BillableTimeLine[];
    total_seconds: number;
    warnings: BillableTimeWarning[];
}

export interface BillableTimeQuery {
    start: string;
    end: string;
    client_id?: string | null;
    project_ids?: string[];
    group?: InvoiceTimeGrouping;
}

const http = api.axios;

function base(organizationId: string): string {
    return `/v1/organizations/${organizationId}`;
}

export const invoicingApi = {
    async getSettings(organizationId: string): Promise<InvoiceSettings> {
        const response = await http.get<{ data: InvoiceSettings }>(
            `${base(organizationId)}/invoice-settings`
        );
        return response.data.data;
    },
    async updateSettings(
        organizationId: string,
        body: InvoiceSettingsBody
    ): Promise<InvoiceSettings> {
        const response = await http.put<{ data: InvoiceSettings }>(
            `${base(organizationId)}/invoice-settings`,
            body
        );
        return response.data.data;
    },

    async getRecipients(
        organizationId: string,
        page: number
    ): Promise<PaginatedResponse<InvoiceRecipient>> {
        const response = await http.get<PaginatedResponse<InvoiceRecipient>>(
            `${base(organizationId)}/invoice-recipients`,
            { params: { page, archived: 'all' } }
        );
        return response.data;
    },
    async createRecipient(
        organizationId: string,
        body: InvoiceRecipientBody
    ): Promise<InvoiceRecipient> {
        const response = await http.post<{ data: InvoiceRecipient }>(
            `${base(organizationId)}/invoice-recipients`,
            body
        );
        return response.data.data;
    },
    async updateRecipient(
        organizationId: string,
        recipientId: string,
        body: InvoiceRecipientBody
    ): Promise<InvoiceRecipient> {
        const response = await http.put<{ data: InvoiceRecipient }>(
            `${base(organizationId)}/invoice-recipients/${recipientId}`,
            body
        );
        return response.data.data;
    },
    async duplicateRecipient(
        organizationId: string,
        recipientId: string,
        body: InvoiceRecipientBody
    ): Promise<InvoiceRecipient> {
        const response = await http.post<{ data: InvoiceRecipient }>(
            `${base(organizationId)}/invoice-recipients/${recipientId}/duplicate`,
            body
        );
        return response.data.data;
    },
    async deleteRecipient(organizationId: string, recipientId: string): Promise<void> {
        await http.delete(`${base(organizationId)}/invoice-recipients/${recipientId}`);
    },

    async getInvoices(
        organizationId: string,
        page: number,
        status: InvoiceStatus | null
    ): Promise<PaginatedResponse<InvoiceIndexEntry>> {
        const response = await http.get<PaginatedResponse<InvoiceIndexEntry>>(
            `${base(organizationId)}/invoices`,
            { params: { page, ...(status !== null ? { status } : {}) } }
        );
        return response.data;
    },
    async getInvoice(organizationId: string, invoiceId: string): Promise<DetailedInvoice> {
        const response = await http.get<{ data: DetailedInvoice }>(
            `${base(organizationId)}/invoices/${invoiceId}`
        );
        return response.data.data;
    },
    async createInvoice(organizationId: string, body: InvoiceBody): Promise<DetailedInvoice> {
        const response = await http.post<{ data: DetailedInvoice }>(
            `${base(organizationId)}/invoices`,
            body
        );
        return response.data.data;
    },
    async updateInvoice(
        organizationId: string,
        invoiceId: string,
        body: InvoiceBody
    ): Promise<DetailedInvoice> {
        const response = await http.put<{ data: DetailedInvoice }>(
            `${base(organizationId)}/invoices/${invoiceId}`,
            body
        );
        return response.data.data;
    },
    async deleteInvoice(organizationId: string, invoiceId: string): Promise<void> {
        await http.delete(`${base(organizationId)}/invoices/${invoiceId}`);
    },
    async copyInvoice(organizationId: string, invoiceId: string): Promise<DetailedInvoice> {
        const response = await http.post<{ data: DetailedInvoice }>(
            `${base(organizationId)}/invoices/${invoiceId}/copy`,
            {}
        );
        return response.data.data;
    },
    async downloadInvoice(organizationId: string, invoiceId: string): Promise<string> {
        const response = await http.post<{ download_link: string }>(
            `${base(organizationId)}/invoices/${invoiceId}/download`,
            { with_e_invoice: false }
        );
        return response.data.download_link;
    },
    async getBillableTime(organizationId: string, query: BillableTimeQuery): Promise<BillableTime> {
        const response = await http.get<{ data: BillableTime }>(
            `${base(organizationId)}/invoices/billable-time`,
            { params: query }
        );
        return response.data.data;
    },
};
