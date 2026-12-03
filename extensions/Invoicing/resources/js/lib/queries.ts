import { useQuery, useQueryClient } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';
import { getCurrentOrganizationId } from '@/utils/useUser';
import { fetchAllPages } from '@/utils/fetchAllPages';
import { useNotificationsStore } from '@/utils/notification';
import {
    invoicingApi,
    type InvoiceRecipient,
    type InvoiceRecipientBody,
    type InvoiceSettingsBody,
    type InvoiceStatus,
} from './api';

export function organizationId(): string {
    const id = getCurrentOrganizationId();
    if (!id) {
        throw new Error('No organization');
    }
    return id;
}

export function useInvoiceSettingsQuery() {
    const query = useQuery({
        queryKey: computed(() => ['invoice-settings', getCurrentOrganizationId()]),
        queryFn: () => invoicingApi.getSettings(organizationId()),
        enabled: () => !!getCurrentOrganizationId(),
        staleTime: 1000 * 30,
    });
    return { ...query, settings: computed(() => query.data.value ?? null) };
}

export function useInvoiceRecipientsQuery() {
    const query = useQuery({
        queryKey: computed(() => ['invoice-recipients', getCurrentOrganizationId()]),
        queryFn: () => fetchAllPages((page) => invoicingApi.getRecipients(organizationId(), page)),
        enabled: () => !!getCurrentOrganizationId(),
        staleTime: 1000 * 30,
    });
    return {
        ...query,
        recipients: computed<InvoiceRecipient[]>(() => query.data.value ?? []),
    };
}

export function useInvoicesQuery(page: Ref<number>, status: Ref<InvoiceStatus | null>) {
    const query = useQuery({
        queryKey: computed(() => [
            'invoices',
            getCurrentOrganizationId(),
            page.value,
            status.value,
        ]),
        queryFn: () => invoicingApi.getInvoices(organizationId(), page.value, status.value),
        enabled: () => !!getCurrentOrganizationId(),
        placeholderData: (previous) => previous,
    });
    return {
        ...query,
        invoices: computed(() => query.data.value?.data ?? []),
        lastPage: computed(() => query.data.value?.meta.last_page ?? 1),
        total: computed(() => query.data.value?.meta.total ?? 0),
        perPage: computed(() => query.data.value?.meta.per_page ?? 15),
    };
}

/**
 * Mutations with notifications; they refresh the cached lists afterwards.
 */
export function useInvoicingMutations() {
    const queryClient = useQueryClient();
    const { handleApiRequestNotifications } = useNotificationsStore();

    function invalidateInvoices() {
        return queryClient.invalidateQueries({ queryKey: ['invoices'] });
    }

    function invalidateRecipients() {
        return queryClient.invalidateQueries({ queryKey: ['invoice-recipients'] });
    }

    return {
        invalidateInvoices,
        invalidateRecipients,
        async saveSettings(body: InvoiceSettingsBody) {
            const settings = await handleApiRequestNotifications(
                () => invoicingApi.updateSettings(organizationId(), body),
                'Invoice settings saved',
                'Failed to save the invoice settings'
            );
            queryClient.setQueryData(['invoice-settings', getCurrentOrganizationId()], settings);
            return settings;
        },
        async createRecipient(body: InvoiceRecipientBody) {
            const recipient = await handleApiRequestNotifications(
                () => invoicingApi.createRecipient(organizationId(), body),
                'Recipient created',
                'Failed to create the recipient'
            );
            await invalidateRecipients();
            return recipient;
        },
        async updateRecipient(id: string, body: InvoiceRecipientBody) {
            const recipient = await handleApiRequestNotifications(
                () => invoicingApi.updateRecipient(organizationId(), id, body),
                'Recipient saved',
                'Failed to save the recipient'
            );
            await invalidateRecipients();
            return recipient;
        },
        async duplicateRecipient(recipient: InvoiceRecipient) {
            const copy = await handleApiRequestNotifications(
                () =>
                    invoicingApi.duplicateRecipient(organizationId(), recipient.id, {
                        name: `${recipient.name} (copy)`,
                    }),
                'Recipient duplicated',
                'Failed to duplicate the recipient'
            );
            await invalidateRecipients();
            return copy;
        },
        async deleteRecipient(id: string) {
            await handleApiRequestNotifications(
                () => invoicingApi.deleteRecipient(organizationId(), id),
                'Recipient deleted',
                'Failed to delete the recipient'
            );
            await invalidateRecipients();
        },
        async setInvoiceStatus(
            id: string,
            status: InvoiceStatus,
            extra: { paid_date?: string } = {}
        ) {
            const invoice = await handleApiRequestNotifications(
                () => invoicingApi.updateInvoice(organizationId(), id, { status, ...extra }),
                'Invoice updated',
                'Failed to update the invoice'
            );
            await invalidateInvoices();
            return invoice;
        },
        async copyInvoice(id: string) {
            const invoice = await handleApiRequestNotifications(
                () => invoicingApi.copyInvoice(organizationId(), id),
                'Invoice duplicated as draft',
                'Failed to duplicate the invoice'
            );
            await invalidateInvoices();
            return invoice;
        },
        async deleteInvoice(id: string) {
            await handleApiRequestNotifications(
                () => invoicingApi.deleteInvoice(organizationId(), id),
                'Invoice deleted',
                'Failed to delete the invoice'
            );
            await Promise.all([invalidateInvoices(), invalidateRecipients()]);
        },
        async downloadInvoice(id: string) {
            const url = await handleApiRequestNotifications(
                () => invoicingApi.downloadInvoice(organizationId(), id),
                undefined,
                'Failed to create the PDF'
            );
            // Note: The link answers with "Content-Disposition: attachment", the page stays open
            window.location.assign(url);
        },
    };
}
