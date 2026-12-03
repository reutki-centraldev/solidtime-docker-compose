import { usePage } from '@inertiajs/vue3';

/**
 * Permissions of the Invoicing module (the core helpers only cover viewing invoices and updating the settings).
 */
export function can(permission: string): boolean {
    const page = usePage<{ auth: { permissions?: string[] } }>();
    const permissions = page.props.auth?.permissions;
    return Array.isArray(permissions) && permissions.includes(permission);
}

export const invoicingPermissions = {
    viewInvoices: () => can('invoices:view'),
    createInvoices: () => can('invoices:create'),
    updateInvoices: () => can('invoices:update'),
    downloadInvoices: () => can('invoices:download'),
    deleteInvoices: () => can('invoices:delete'),
    viewRecipients: () => can('invoice-recipients:view'),
    createRecipients: () => can('invoice-recipients:create'),
    updateRecipients: () => can('invoice-recipients:update'),
    deleteRecipients: () => can('invoice-recipients:delete'),
    viewSettings: () => can('invoice-settings:view'),
    updateSettings: () => can('invoice-settings:update'),
    viewAllTimeEntries: () => can('time-entries:view:all'),
};
