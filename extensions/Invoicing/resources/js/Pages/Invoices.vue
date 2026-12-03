<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { PlusIcon } from '@heroicons/vue/16/solid';
import {
    ArrowDownTrayIcon,
    CheckCircleIcon,
    DocumentDuplicateIcon,
    PaperAirplaneIcon,
    PencilSquareIcon,
    TrashIcon,
    XCircleIcon,
} from '@heroicons/vue/20/solid';
import { FileText } from '@lucide/vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import Pagination from '@/packages/ui/src/Pagination.vue';
import TableHeading from '@/Components/Common/TableHeading.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/packages/ui/src';
import InvoicingShell from '../Components/InvoicingShell.vue';
import InvoiceStatusBadge from '../Components/InvoiceStatusBadge.vue';
import EmptyState from '../Components/EmptyState.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';
import RowActionsButton from '../Components/RowActionsButton.vue';
import { useInvoicesQuery, useInvoiceSettingsQuery, useInvoicingMutations } from '../lib/queries';
import { useInvoiceFormatting, statusLabels, today } from '../lib/format';
import { invoicingPermissions as can } from '../lib/permissions';
import type { InvoiceIndexEntry, InvoiceStatus } from '../lib/api';

const page = ref(1);
const status = ref<InvoiceStatus | null>(null);
watch(status, () => (page.value = 1));

const { invoices, total, perPage, isLoading, isError } = useInvoicesQuery(page, status);
const { settings } = useInvoiceSettingsQuery();
const { money, date } = useInvoiceFormatting();
const mutations = useInvoicingMutations();

const statusFilters: { value: InvoiceStatus | null; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'draft', label: statusLabels.draft },
    { value: 'sent', label: statusLabels.sent },
    { value: 'paid', label: statusLabels.paid },
    { value: 'cancelled', label: statusLabels.cancelled },
];

const needsSetup = computed(() => settings.value !== null && !settings.value.seller_name);

function isOverdue(invoice: InvoiceIndexEntry): boolean {
    return invoice.status === 'sent' && invoice.due_at !== null && invoice.due_at < today();
}

function open(invoice: InvoiceIndexEntry) {
    router.visit(`/invoices/${invoice.id}`);
}

async function duplicate(invoice: InvoiceIndexEntry) {
    const copy = await mutations.copyInvoice(invoice.id);
    router.visit(`/invoices/${copy.id}`);
}

const pendingDelete = ref<InvoiceIndexEntry | null>(null);
const showDelete = ref(false);
function askDelete(invoice: InvoiceIndexEntry) {
    pendingDelete.value = invoice;
    showDelete.value = true;
}
async function confirmDelete() {
    if (pendingDelete.value) {
        await mutations.deleteInvoice(pendingDelete.value.id);
    }
}

const pendingCancel = ref<InvoiceIndexEntry | null>(null);
const showCancel = ref(false);
function askCancel(invoice: InvoiceIndexEntry) {
    pendingCancel.value = invoice;
    showCancel.value = true;
}
async function confirmCancel() {
    if (pendingCancel.value) {
        await mutations.setInvoiceStatus(pendingCancel.value.id, 'cancelled');
    }
}
</script>

<template>
    <InvoicingShell title="Invoices">
        <template #actions>
            <SecondaryButton
                v-if="can.createInvoices()"
                :icon="PlusIcon"
                data-testid="create_invoice"
                @click="router.visit('/invoices/create')"
                >Create Invoice</SecondaryButton
            >
        </template>

        <MainContainer
            v-if="needsSetup && can.viewSettings()"
            class="py-3 border-b border-default-background-separator">
            <p class="text-sm text-text-secondary">
                Add your company details once in
                <Link href="/invoices/settings" class="text-text-primary underline">Settings</Link>,
                then every new invoice starts prefilled.
            </p>
        </MainContainer>

        <MainContainer class="py-3 border-b border-default-background-separator">
            <div role="group" aria-label="Filter by status" class="flex flex-wrap gap-1">
                <button
                    v-for="filter in statusFilters"
                    :key="filter.label"
                    type="button"
                    :aria-pressed="status === filter.value"
                    :data-state="status === filter.value ? 'active' : 'inactive'"
                    class="rounded-md px-2.5 border py-1 text-xs font-medium text-text-tertiary hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-tab-background data-[state=active]:border-input-border data-[state=active]:text-text-primary border-tab-border"
                    @click="status = filter.value">
                    {{ filter.label }}
                </button>
            </div>
        </MainContainer>

        <div class="flow-root max-w-[100vw] overflow-x-auto">
            <div class="inline-block min-w-full align-middle">
                <div
                    role="table"
                    aria-label="Invoices"
                    data-testid="invoice_table"
                    class="grid min-w-full text-sm"
                    style="grid-template-columns: minmax(220px, 1fr) 120px 120px 150px 120px 64px">
                    <TableHeading>
                        <div
                            role="columnheader"
                            class="py-1.5 pr-3 text-left font-semibold text-text-primary pl-4 sm:pl-6 lg:pl-8 3xl:pl-12">
                            Invoice
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Date
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Due
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-right font-semibold text-text-primary">
                            Amount
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Status
                        </div>
                        <div role="columnheader" class="pr-4 sm:pr-6 lg:pr-8 3xl:pr-12">
                            <span class="sr-only">Actions</span>
                        </div>
                    </TableHeading>

                    <div
                        v-if="isLoading"
                        class="col-span-full py-16 text-center text-text-secondary">
                        Loading invoices…
                    </div>
                    <div
                        v-else-if="isError"
                        class="col-span-full py-16 text-center text-text-secondary">
                        The invoices could not be loaded. Please reload the page.
                    </div>
                    <div v-else-if="invoices.length === 0" class="col-span-full">
                        <EmptyState
                            :icon="FileText"
                            :title="
                                status === null
                                    ? 'No invoices yet'
                                    : `No ${statusLabels[status].toLowerCase()} invoices`
                            "
                            :description="
                                status === null
                                    ? 'Create an invoice from your billable time or add lines by hand.'
                                    : 'Invoices with this status will show up here.'
                            ">
                            <PrimaryButton
                                v-if="status === null && can.createInvoices()"
                                type="button"
                                :icon="PlusIcon"
                                @click="router.visit('/invoices/create')"
                                >Create your first invoice</PrimaryButton
                            >
                        </EmptyState>
                    </div>

                    <div
                        v-for="invoice in invoices"
                        :key="invoice.id"
                        role="row"
                        class="contents group [&>*]:transition [&>*]:border-row-separator [&>*]:bg-row-background [&>*]:border-b [&>*]:cursor-pointer hover:[&>*]:bg-white/5"
                        data-testid="invoice_row"
                        @click="open(invoice)">
                        <div role="cell" class="py-3 pr-3 pl-4 sm:pl-6 lg:pl-8 3xl:pl-12 min-w-0">
                            <Link
                                :href="`/invoices/${invoice.id}`"
                                class="font-medium text-text-primary focus-visible:outline-none focus-visible:underline"
                                @click.stop
                                >{{ invoice.reference }}</Link
                            >
                            <div class="text-text-secondary text-xs truncate">
                                {{ invoice.recipient }}
                            </div>
                        </div>
                        <div role="cell" class="px-3 py-3 flex items-center text-text-secondary">
                            {{ date(invoice.date) }}
                        </div>
                        <div
                            role="cell"
                            class="px-3 py-3 flex items-center"
                            :class="isOverdue(invoice) ? 'text-red-400' : 'text-text-secondary'">
                            {{ date(invoice.due_at) }}
                            <span v-if="isOverdue(invoice)" class="sr-only">(overdue)</span>
                        </div>
                        <div
                            role="cell"
                            class="px-3 py-3 flex items-center justify-end font-medium text-text-primary tabular-nums">
                            {{ money(invoice.total, invoice.currency) }}
                        </div>
                        <div role="cell" class="px-3 py-3 flex items-center">
                            <InvoiceStatusBadge :status="invoice.status"></InvoiceStatusBadge>
                        </div>
                        <div
                            role="cell"
                            class="flex items-center justify-end pr-4 sm:pr-6 lg:pr-8 3xl:pr-12"
                            @click.stop>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <RowActionsButton
                                        :label="`Actions for invoice ${invoice.reference}`"></RowActionsButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent class="min-w-[180px]" align="end">
                                    <DropdownMenuItem
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="open(invoice)">
                                        <PencilSquareIcon class="w-5 text-icon-active" />
                                        <span>{{
                                            invoice.status === 'draft' && can.updateInvoices()
                                                ? 'Edit'
                                                : 'View'
                                        }}</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="can.downloadInvoices()"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="mutations.downloadInvoice(invoice.id)">
                                        <ArrowDownTrayIcon class="w-5 text-icon-active" />
                                        <span>Download PDF</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="can.createInvoices()"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="duplicate(invoice)">
                                        <DocumentDuplicateIcon class="w-5 text-icon-active" />
                                        <span>Duplicate</span>
                                    </DropdownMenuItem>
                                    <template v-if="can.updateInvoices()">
                                        <DropdownMenuItem
                                            v-if="
                                                invoice.status === 'draft' ||
                                                invoice.status === 'paid'
                                            "
                                            class="flex items-center space-x-3 cursor-pointer"
                                            @click="mutations.setInvoiceStatus(invoice.id, 'sent')">
                                            <PaperAirplaneIcon class="w-5 text-icon-active" />
                                            <span>{{
                                                invoice.status === 'paid'
                                                    ? 'Mark as unpaid'
                                                    : 'Mark as sent'
                                            }}</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="
                                                invoice.status === 'draft' ||
                                                invoice.status === 'sent'
                                            "
                                            class="flex items-center space-x-3 cursor-pointer"
                                            @click="
                                                mutations.setInvoiceStatus(invoice.id, 'paid', {
                                                    paid_date: today(),
                                                })
                                            ">
                                            <CheckCircleIcon class="w-5 text-icon-active" />
                                            <span>Mark as paid</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="
                                                invoice.status === 'sent' ||
                                                invoice.status === 'draft'
                                            "
                                            class="flex items-center space-x-3 cursor-pointer"
                                            @click="askCancel(invoice)">
                                            <XCircleIcon class="w-5 text-icon-active" />
                                            <span>Cancel invoice</span>
                                        </DropdownMenuItem>
                                    </template>
                                    <template
                                        v-if="invoice.status === 'draft' && can.deleteInvoices()">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            class="flex items-center space-x-3 cursor-pointer text-destructive focus:text-destructive"
                                            @click="askDelete(invoice)">
                                            <TrashIcon class="w-5" />
                                            <span>Delete</span>
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <Pagination
            v-if="total > perPage"
            v-model:page="page"
            :total="total"
            :items-per-page="perPage"></Pagination>

        <ConfirmDialog
            v-model:show="showDelete"
            title="Delete draft?"
            confirm-label="Delete draft"
            danger
            @confirm="confirmDelete">
            Draft <strong class="text-text-primary">{{ pendingDelete?.reference }}</strong> will be
            deleted and its time entries become billable again. If it has the latest number, the
            number is given back.
        </ConfirmDialog>
        <ConfirmDialog
            v-model:show="showCancel"
            title="Cancel invoice?"
            confirm-label="Cancel invoice"
            danger
            @confirm="confirmCancel">
            Invoice <strong class="text-text-primary">{{ pendingCancel?.reference }}</strong> keeps
            its number but is marked as cancelled. Its time entries become billable again. This
            can't be undone.
        </ConfirmDialog>
    </InvoicingShell>
</template>
