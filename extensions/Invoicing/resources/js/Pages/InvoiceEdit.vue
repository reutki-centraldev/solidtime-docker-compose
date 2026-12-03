<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useQueryClient } from '@tanstack/vue-query';
import { PlusIcon } from '@heroicons/vue/16/solid';
import {
    ArrowDownTrayIcon,
    ArrowLeftIcon,
    CheckCircleIcon,
    ClockIcon,
    DocumentDuplicateIcon,
    LockClosedIcon,
    PaperAirplaneIcon,
    SparklesIcon,
    TrashIcon,
    XCircleIcon,
    XMarkIcon,
} from '@heroicons/vue/20/solid';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import TextareaInput from '@/packages/ui/src/Input/TextareaInput.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import Card from '@/Components/Common/Card.vue';
import InvoicingShell from '../Components/InvoicingShell.vue';
import InvoiceStatusBadge from '../Components/InvoiceStatusBadge.vue';
import FormField from '../Components/FormField.vue';
import NativeSelect from '../Components/NativeSelect.vue';
import DateInput from '../Components/DateInput.vue';
import LogoInput from '../Components/LogoInput.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';
import RecipientModal from '../Components/RecipientModal.vue';
import BillableTimeModal from '../Components/BillableTimeModal.vue';
import {
    invoicingApi,
    type BillableTimeLine,
    type DetailedInvoice,
    type InvoiceBody,
    type InvoiceDiscountType,
    type InvoiceLayout,
    type InvoiceRecipient,
    type InvoiceStatus,
} from '../lib/api';
import {
    organizationId,
    useInvoiceRecipientsQuery,
    useInvoiceSettingsQuery,
    useInvoicingMutations,
} from '../lib/queries';
import {
    addDays,
    calculateTotals,
    centsToInput,
    formatHoursMinutes,
    formatPercent,
    inputToCents,
    inputToPercent,
    lineTotal,
    percentToInput,
    recipientHasTemplate,
    statusLabels,
    today,
    useInvoiceFormatting,
} from '../lib/format';
import { currencyOptions, countryOptions } from '../lib/regions';
import { submitForm, type FieldErrors } from '../lib/errors';
import { invoicingPermissions as can } from '../lib/permissions';

const props = defineProps<{
    invoiceId: string | null;
}>();

const page = usePage();
const queryClient = useQueryClient();
const { settings } = useInvoiceSettingsQuery();
const { recipients, isLoading: recipientsLoading } = useInvoiceRecipientsQuery();
const { money, organizationCurrency } = useInvoiceFormatting();
const mutations = useInvoicingMutations();

interface Line {
    key: number;
    id: string | null;
    name: string;
    description: string;
    quantity: number | string;
    unit_price: number | string | null;
    project_id: string | null;
    task_id: string | null;
    time_entry_ids: string[];
    seconds: number | null;
}

interface Form {
    invoice_recipient_id: string | null;
    reference: string;
    date: string | null;
    due_at: string | null;
    paid_date: string | null;
    billing_period_start: string | null;
    billing_period_end: string | null;
    currency: string | null;
    layout: string | null;
    tax_rate: number | string | null;
    discount_type: InvoiceDiscountType;
    discount_amount: number | string | null;
    is_eu_reverse_charge: boolean;
    payment_iban: string;
    payment_terms: string;
    notes: string;
    footer: string;
    seller_name: string;
    seller_vatin: string;
    seller_address_line_1: string;
    seller_address_line_2: string;
    seller_address_line_3: string;
    seller_address_post_code: string;
    seller_address_city: string;
    seller_address_country: string | null;
    seller_phone: string;
    seller_email: string;
    seller_logo: string | null | undefined;
    lines: Line[];
}

let lineKey = 0;
function newLine(values: Partial<Line> = {}): Line {
    return {
        key: lineKey++,
        id: null,
        name: '',
        description: '',
        quantity: 1,
        unit_price: null,
        project_id: null,
        task_id: null,
        time_entry_ids: [],
        seconds: null,
        ...values,
    };
}

const invoice = ref<DetailedInvoice | null>(null);
const form = ref<Form | null>(null);
const errors = ref<FieldErrors>({});
const loadError = ref(false);
const saving = ref(false);
const dirty = ref(false);
/** Recipient whose template was applied to the form (create only) */
const templateRecipient = ref<InvoiceRecipient | null>(null);

const isNew = computed(() => props.invoiceId === null);
const status = computed<InvoiceStatus>(() => invoice.value?.status ?? 'draft');
const contentEditable = computed(
    () => status.value === 'draft' && (isNew.value ? can.createInvoices() : can.updateInvoices())
);
const canEditAfterDraft = computed(
    () => !isNew.value && can.updateInvoices() && status.value !== 'cancelled'
);

function blankForm(): Form {
    return {
        invoice_recipient_id: null,
        reference: '',
        date: today(),
        due_at: null,
        paid_date: null,
        billing_period_start: null,
        billing_period_end: null,
        currency: organizationCurrency.value,
        layout: null,
        tax_rate: null,
        discount_type: 'fixed',
        discount_amount: null,
        is_eu_reverse_charge: false,
        payment_iban: '',
        payment_terms: '',
        notes: '',
        footer: '',
        seller_name: '',
        seller_vatin: '',
        seller_address_line_1: '',
        seller_address_line_2: '',
        seller_address_line_3: '',
        seller_address_post_code: '',
        seller_address_city: '',
        seller_address_country: null,
        seller_phone: '',
        seller_email: '',
        seller_logo: undefined,
        lines: [newLine()],
    };
}

function formFromInvoice(value: DetailedInvoice): Form {
    return {
        invoice_recipient_id: value.invoice_recipient_id,
        reference: value.reference,
        date: value.date,
        due_at: value.due_at,
        paid_date: value.paid_date,
        billing_period_start: value.billing_period_start,
        billing_period_end: value.billing_period_end,
        currency: value.currency,
        layout: value.layout,
        tax_rate: percentToInput(value.tax_rate),
        discount_type: value.discount_type,
        discount_amount:
            value.discount_type === 'percentage'
                ? percentToInput(value.discount_amount)
                : centsToInput(value.discount_amount),
        is_eu_reverse_charge: value.is_eu_reverse_charge,
        payment_iban: value.payment_iban ?? '',
        payment_terms: value.payment_terms ?? '',
        notes: value.notes ?? '',
        footer: value.footer ?? '',
        seller_name: value.seller_name ?? '',
        seller_vatin: value.seller_vatin ?? '',
        seller_address_line_1: value.seller_address_line_1 ?? '',
        seller_address_line_2: value.seller_address_line_2 ?? '',
        seller_address_line_3: value.seller_address_line_3 ?? '',
        seller_address_post_code: value.seller_address_post_code ?? '',
        seller_address_city: value.seller_address_city ?? '',
        seller_address_country: value.seller_address_country,
        seller_phone: value.seller_phone ?? '',
        seller_email: value.seller_email ?? '',
        seller_logo: undefined,
        lines: value.entries.map((entry) =>
            newLine({
                id: entry.id,
                name: entry.name,
                description: entry.description ?? '',
                quantity: entry.quantity,
                unit_price: centsToInput(entry.unit_price),
                project_id: entry.project_id,
                task_id: entry.task_id,
                time_entry_ids: entry.time_entry_ids,
            })
        ),
    };
}

/**
 * Fills the form of a new invoice with the template of the recipient, falling back to the invoice settings.
 */
function applyTemplate(recipient: InvoiceRecipient | null) {
    if (!form.value) {
        return;
    }
    const defaults = settings.value;
    const value = form.value;
    value.currency = recipient?.currency_default ?? organizationCurrency.value;
    value.layout = recipient?.layout_default ?? defaults?.layout_default ?? 'classic';
    value.tax_rate = percentToInput(recipient?.tax_rate_default ?? defaults?.tax_rate_default ?? 0);
    value.payment_iban = recipient?.payment_iban_default ?? defaults?.payment_iban_default ?? '';
    value.payment_terms = recipient?.payment_terms_default ?? defaults?.payment_terms_default ?? '';
    value.notes = recipient?.notes_default ?? defaults?.notes_default ?? '';
    value.footer = recipient?.footer_default ?? defaults?.footer_default ?? '';
    const dueDays = recipient?.due_days_default ?? defaults?.due_days_default ?? null;
    value.due_at = dueDays !== null && value.date ? addDays(value.date, dueDays) : null;
    templateRecipient.value = recipient;
}

function applySellerDefaults() {
    if (!form.value || !settings.value) {
        return;
    }
    const defaults = settings.value;
    Object.assign(form.value, {
        seller_name: defaults.seller_name ?? '',
        seller_vatin: defaults.seller_vatin ?? '',
        seller_address_line_1: defaults.seller_address_line_1 ?? '',
        seller_address_line_2: defaults.seller_address_line_2 ?? '',
        seller_address_line_3: defaults.seller_address_line_3 ?? '',
        seller_address_post_code: defaults.seller_address_post_code ?? '',
        seller_address_city: defaults.seller_address_city ?? '',
        seller_address_country: defaults.seller_address_country,
        seller_phone: defaults.seller_phone ?? '',
        seller_email: defaults.seller_email ?? '',
    });
}

async function loadInvoice() {
    if (props.invoiceId === null) {
        return;
    }
    try {
        invoice.value = await invoicingApi.getInvoice(organizationId(), props.invoiceId);
        form.value = formFromInvoice(invoice.value);
        dirty.value = false;
    } catch {
        loadError.value = true;
    }
}

// Create: wait for the settings (and the recipients for ?recipient=) before filling the form
watch(
    [settings, recipients, recipientsLoading],
    () => {
        if (!isNew.value || form.value !== null || settings.value === null) {
            return;
        }
        form.value = blankForm();
        applySellerDefaults();
        const preselected = new URLSearchParams(page.url.split('?')[1] ?? '').get('recipient');
        const recipient = preselected
            ? (recipients.value.find((item) => item.id === preselected) ?? null)
            : null;
        if (preselected && recipient === null && recipientsLoading.value) {
            // Note: The recipients are not loaded yet; try again when they are
            form.value = null;
            return;
        }
        form.value.invoice_recipient_id = recipient && !recipient.is_archived ? recipient.id : null;
        applyTemplate(recipient && !recipient.is_archived ? recipient : null);
        dirty.value = false;
    },
    { immediate: true }
);

if (!isNew.value) {
    loadInvoice();
}

watch(
    form,
    () => {
        dirty.value = true;
    },
    { deep: true, flush: 'sync' }
);

const selectedRecipient = computed(
    () =>
        recipients.value.find((recipient) => recipient.id === form.value?.invoice_recipient_id) ??
        invoice.value?.recipient ??
        null
);

function onRecipientChange(id: string | null) {
    if (!form.value) {
        return;
    }
    form.value.invoice_recipient_id = id;
    if (isNew.value) {
        applyTemplate(recipients.value.find((recipient) => recipient.id === id) ?? null);
    }
}

// Keep the due date distance of the template when the invoice date changes (create only)
watch(
    () => form.value?.date,
    (date, previous) => {
        if (!isNew.value || !form.value || !date || !previous || !form.value.due_at) {
            return;
        }
        const days = Math.round((Date.parse(form.value.due_at) - Date.parse(previous)) / 86400000);
        form.value.due_at = addDays(date, days);
    }
);

const recipientOptions = computed(() =>
    recipients.value
        .filter(
            (recipient) =>
                !recipient.is_archived || recipient.id === form.value?.invoice_recipient_id
        )
        .sort((a, b) => a.name.localeCompare(b.name))
        .map((recipient) => ({
            value: recipient.id,
            label: recipient.is_archived ? `${recipient.name} (archived)` : recipient.name,
        }))
);

const layoutOptions = [
    { value: 'classic', label: 'Classic' },
    { value: 'compact', label: 'Compact' },
];

const currency = computed(() => form.value?.currency ?? organizationCurrency.value);

const linesInCents = computed(() =>
    (form.value?.lines ?? []).map((line) => ({
        unit_price: inputToCents(line.unit_price),
        quantity: Number(line.quantity) || 0,
    }))
);

const totals = computed(() => {
    const value = form.value;
    if (!value) {
        return calculateTotals([], 'fixed', 0, 0, false);
    }
    const discount =
        value.discount_type === 'percentage'
            ? (inputToPercent(value.discount_amount) ?? 0)
            : inputToCents(value.discount_amount);
    return calculateTotals(
        linesInCents.value,
        value.discount_type,
        discount,
        inputToPercent(value.tax_rate) ?? 0,
        value.is_eu_reverse_charge
    );
});

const usedTimeEntryIds = computed(() =>
    (form.value?.lines ?? []).flatMap((line) => line.time_entry_ids)
);

function addLine() {
    form.value?.lines.push(newLine());
}

function removeLine(index: number) {
    form.value?.lines.splice(index, 1);
}

function moveLine(index: number, direction: -1 | 1) {
    const lines = form.value?.lines;
    if (!lines) {
        return;
    }
    const target = index + direction;
    if (target < 0 || target >= lines.length) {
        return;
    }
    const [line] = lines.splice(index, 1);
    lines.splice(target, 0, line!);
}

const showBillableTime = ref(false);
function addBillableTime(lines: BillableTimeLine[], period: { start: string; end: string }) {
    if (!form.value) {
        return;
    }
    // Note: Replace a single empty line, which new invoices start with
    const current = form.value.lines;
    if (current.length === 1 && current[0]!.name.trim() === '' && current[0]!.unit_price === null) {
        current.splice(0, 1);
    }
    for (const line of lines) {
        current.push(
            newLine({
                name: line.name,
                description: line.description ?? '',
                quantity: line.quantity,
                unit_price: centsToInput(line.unit_price),
                project_id: line.project_id,
                task_id: line.task_id,
                time_entry_ids: line.time_entry_ids,
                seconds: line.seconds,
            })
        );
    }
    form.value.billing_period_start ??= period.start;
    form.value.billing_period_end ??= period.end;
}

const showRecipientModal = ref(false);
function onRecipientCreated(recipient: InvoiceRecipient) {
    onRecipientChange(recipient.id);
}

function nullable(value: string): string | null {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
}

function buildBody(): InvoiceBody {
    const value = form.value!;
    const body: InvoiceBody = {
        due_at: value.due_at,
        notes: nullable(value.notes),
    };
    if (status.value === 'paid' || value.paid_date !== null) {
        body.paid_date = value.paid_date;
    }
    if (!contentEditable.value) {
        return body;
    }
    Object.assign(body, {
        invoice_recipient_id: value.invoice_recipient_id ?? undefined,
        date: value.date ?? undefined,
        billing_period_start: value.billing_period_start,
        billing_period_end: value.billing_period_end,
        currency: value.currency ?? undefined,
        layout: (value.layout ?? 'classic') as InvoiceLayout,
        tax_rate: inputToPercent(value.tax_rate) ?? 0,
        discount_type: value.discount_type,
        discount_amount:
            value.discount_type === 'percentage'
                ? (inputToPercent(value.discount_amount) ?? 0)
                : inputToCents(value.discount_amount),
        is_eu_reverse_charge: value.is_eu_reverse_charge,
        payment_iban: nullable(value.payment_iban),
        payment_terms: nullable(value.payment_terms),
        footer: nullable(value.footer),
        seller_name: value.seller_name.trim(),
        seller_vatin: nullable(value.seller_vatin),
        seller_address_line_1: nullable(value.seller_address_line_1),
        seller_address_line_2: nullable(value.seller_address_line_2),
        seller_address_line_3: nullable(value.seller_address_line_3),
        seller_address_post_code: nullable(value.seller_address_post_code),
        seller_address_city: nullable(value.seller_address_city),
        seller_address_country: value.seller_address_country,
        seller_phone: nullable(value.seller_phone),
        seller_email: nullable(value.seller_email),
        entries: value.lines.map((line) => ({
            ...(line.id ? { id: line.id } : {}),
            name: line.name.trim(),
            description: nullable(line.description),
            quantity: Number(line.quantity) || 0,
            unit_price: inputToCents(line.unit_price),
            project_id: line.project_id,
            task_id: line.task_id,
            time_entry_ids: line.time_entry_ids,
        })),
    } satisfies InvoiceBody);
    const reference = value.reference.trim();
    if (reference !== '') {
        body.reference = reference;
    } else if (isNew.value) {
        delete body.reference;
    }
    // Note: Omitting the logo on create lets the server copy the logo of the template or the settings
    if (value.seller_logo !== undefined) {
        body.seller_logo = value.seller_logo;
    }
    return body;
}

/** Maps server errors of entries ("entries.0.name") to the line inputs */
function lineError(index: number, field: string): string | undefined {
    return errors.value[`entries.${index}.${field}`];
}

async function save(extra: Partial<InvoiceBody> = {}): Promise<boolean> {
    if (!form.value || saving.value) {
        return false;
    }
    saving.value = true;
    const body = { ...buildBody(), ...extra };
    const saved = await submitForm(
        () =>
            isNew.value
                ? invoicingApi.createInvoice(organizationId(), body)
                : invoicingApi.updateInvoice(organizationId(), props.invoiceId!, body),
        errors,
        isNew.value ? 'Invoice created' : 'Invoice saved'
    );
    saving.value = false;
    if (saved === null) {
        return false;
    }
    await mutations.invalidateInvoices();
    queryClient.invalidateQueries({ queryKey: ['invoice-settings'] });
    if (isNew.value) {
        dirty.value = false;
        router.visit(`/invoices/${saved.id}`, { replace: true });
        return true;
    }
    invoice.value = saved;
    form.value = formFromInvoice(saved);
    dirty.value = false;
    return true;
}

async function changeStatus(target: InvoiceStatus) {
    if (!invoice.value) {
        return;
    }
    const extra: Partial<InvoiceBody> = { status: target };
    if (target === 'paid' && !form.value?.paid_date) {
        extra.paid_date = today();
    }
    // Note: Unsaved changes of a draft are saved together with the status change
    await save(extra);
}

async function download() {
    if (!invoice.value) {
        return;
    }
    if (dirty.value && contentEditable.value) {
        const saved = await save();
        if (!saved) {
            return;
        }
    }
    await mutations.downloadInvoice(invoice.value.id);
}

async function duplicate() {
    if (!invoice.value) {
        return;
    }
    const copy = await mutations.copyInvoice(invoice.value.id);
    router.visit(`/invoices/${copy.id}`);
}

const showDelete = ref(false);
async function confirmDelete() {
    if (!invoice.value) {
        return;
    }
    await mutations.deleteInvoice(invoice.value.id);
    dirty.value = false;
    router.visit('/invoices');
}

const showCancel = ref(false);

const showSeller = ref(false);
const sellerSummary = computed(() => {
    const value = form.value;
    if (!value) {
        return '';
    }
    return [
        value.seller_name,
        value.seller_address_line_1,
        [value.seller_address_post_code, value.seller_address_city].filter(Boolean).join(' '),
    ]
        .filter((part) => part && part.trim() !== '')
        .join(' · ');
});

const logoUrl = computed(() => {
    if (!isNew.value) {
        return invoice.value?.seller_logo_url ?? null;
    }
    return selectedRecipient.value?.logo_url ?? settings.value?.logo_url ?? null;
});

const referencePlaceholder = computed(() => {
    if (!isNew.value) {
        return '';
    }
    const format = selectedRecipient.value?.reference_format;
    if (format) {
        return `Automatic (${format})`;
    }
    return settings.value ? `Automatic (${settings.value.next_reference})` : 'Automatic';
});

const title = computed(() =>
    isNew.value ? 'New Invoice' : `Invoice ${invoice.value?.reference ?? ''}`
);

// Warn before leaving with unsaved changes
const removeLeaveGuard = router.on('before', (event) => {
    if (
        dirty.value &&
        !saving.value &&
        event.detail.visit.method === 'get' &&
        form.value !== null
    ) {
        return window.confirm('You have unsaved changes. Leave this page anyway?');
    }
    return true;
});
onBeforeUnmount(removeLeaveGuard);
</script>

<template>
    <InvoicingShell :title="title">
        <template #actions>
            <template v-if="!isNew && invoice">
                <SecondaryButton
                    v-if="can.downloadInvoices()"
                    :icon="ArrowDownTrayIcon"
                    @click="download"
                    >PDF</SecondaryButton
                >
                <SecondaryButton
                    v-if="can.createInvoices()"
                    :icon="DocumentDuplicateIcon"
                    @click="duplicate"
                    >Duplicate</SecondaryButton
                >
            </template>
            <PrimaryButton
                v-if="form && (contentEditable || canEditAfterDraft)"
                type="button"
                :loading="saving"
                :disabled="saving"
                data-testid="invoice_save"
                @click="save()">
                {{ isNew ? 'Create draft' : 'Save' }}
            </PrimaryButton>
        </template>

        <MainContainer class="py-4 sm:py-6">
            <Link
                href="/invoices"
                class="inline-flex items-center gap-1 text-sm text-text-secondary hover:text-text-primary mb-4">
                <ArrowLeftIcon class="size-4" aria-hidden="true" /> All invoices
            </Link>

            <p v-if="loadError" class="text-text-secondary">
                This invoice could not be loaded. It may have been deleted or you lack the
                permission to view it.
            </p>
            <p v-else-if="!form" class="text-text-secondary">Loading…</p>

            <div
                v-else
                class="invoicing-form grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start">
                <div class="space-y-6 min-w-0">
                    <!-- Status -->
                    <div v-if="!isNew && invoice" class="flex flex-wrap items-center gap-3">
                        <h1 class="text-lg font-semibold text-text-primary">
                            Invoice {{ invoice.reference }}
                        </h1>
                        <InvoiceStatusBadge :status="invoice.status" />
                        <span
                            v-if="!contentEditable"
                            class="inline-flex items-center gap-1 text-xs text-text-secondary">
                            <LockClosedIcon class="size-3.5" aria-hidden="true" />
                            {{
                                status === 'draft'
                                    ? 'Read only'
                                    : 'Only notes, due date and payment can change'
                            }}
                        </span>
                    </div>
                    <h1 v-else class="text-lg font-semibold text-text-primary">New invoice</h1>

                    <!-- Bill to -->
                    <Card>
                        <div
                            class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <FormField
                                id="invoice_recipient"
                                label="Bill to"
                                :error="errors.invoice_recipient_id"
                                class="sm:col-span-2">
                                <div class="flex gap-2">
                                    <NativeSelect
                                        id="invoice_recipient"
                                        :model-value="form.invoice_recipient_id"
                                        :options="recipientOptions"
                                        empty-label="Choose a recipient"
                                        :disabled="!contentEditable"
                                        @update:model-value="onRecipientChange" />
                                    <SecondaryButton
                                        v-if="contentEditable && can.createRecipients()"
                                        :icon="PlusIcon"
                                        aria-label="New recipient"
                                        @click="showRecipientModal = true"></SecondaryButton>
                                </div>
                            </FormField>
                            <FormField
                                id="invoice_reference"
                                label="Invoice number"
                                :error="errors.reference">
                                <TextInput
                                    id="invoice_reference"
                                    v-model="form.reference"
                                    class="w-full"
                                    :disabled="!contentEditable"
                                    :placeholder="referencePlaceholder" />
                            </FormField>
                            <FormField
                                id="invoice_currency"
                                label="Currency"
                                :error="errors.currency">
                                <NativeSelect
                                    id="invoice_currency"
                                    v-model="form.currency"
                                    :options="currencyOptions()"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField id="invoice_date" label="Invoice date" :error="errors.date">
                                <DateInput v-model="form.date" :disabled="!contentEditable" />
                            </FormField>
                            <FormField id="invoice_due" label="Due date" :error="errors.due_at">
                                <DateInput
                                    v-model="form.due_at"
                                    clearable
                                    :disabled="!contentEditable && !canEditAfterDraft" />
                            </FormField>
                            <FormField
                                id="invoice_period_start"
                                label="Billing period from"
                                :error="errors.billing_period_start">
                                <DateInput
                                    v-model="form.billing_period_start"
                                    clearable
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_period_end"
                                label="Billing period to"
                                :error="errors.billing_period_end">
                                <DateInput
                                    v-model="form.billing_period_end"
                                    clearable
                                    :disabled="!contentEditable" />
                            </FormField>
                            <div
                                v-if="selectedRecipient"
                                class="sm:col-span-2 lg:col-span-4 text-sm text-text-secondary">
                                <span class="text-text-primary">{{ selectedRecipient.name }}</span>
                                <template v-if="selectedRecipient.address_line_1">
                                    · {{ selectedRecipient.address_line_1 }},
                                    {{
                                        [
                                            selectedRecipient.address_post_code,
                                            selectedRecipient.address_city,
                                        ]
                                            .filter(Boolean)
                                            .join(' ')
                                    }}
                                </template>
                                <template v-if="selectedRecipient.vatin">
                                    · VAT {{ selectedRecipient.vatin }}</template
                                >
                                <p
                                    v-if="
                                        isNew &&
                                        templateRecipient &&
                                        templateRecipient.id === selectedRecipient.id
                                    "
                                    class="mt-1 inline-flex items-center gap-1 text-xs text-text-tertiary">
                                    <SparklesIcon class="size-3.5" aria-hidden="true" />
                                    <template v-if="recipientHasTemplate(templateRecipient)">
                                        Prefilled from the recipient's invoice template and your
                                        invoice settings.
                                    </template>
                                    <template v-else>
                                        Prefilled from your invoice settings. This recipient has no
                                        invoice template.
                                    </template>
                                </p>
                            </div>
                        </div>
                    </Card>

                    <!-- Lines -->
                    <Card>
                        <div
                            class="px-4 sm:px-6 py-3 border-b border-card-background-separator flex flex-wrap gap-2 justify-between items-center">
                            <h2 class="font-semibold text-text-primary">Lines</h2>
                            <div v-if="contentEditable" class="flex flex-wrap gap-2">
                                <SecondaryButton
                                    v-if="can.viewAllTimeEntries()"
                                    size="small"
                                    :icon="ClockIcon"
                                    data-testid="add_billable_time"
                                    @click="showBillableTime = true">
                                    Add billable time
                                </SecondaryButton>
                                <SecondaryButton
                                    size="small"
                                    :icon="PlusIcon"
                                    data-testid="add_line"
                                    @click="addLine"
                                    >Add line</SecondaryButton
                                >
                            </div>
                        </div>
                        <p v-if="errors.entries" class="px-4 sm:px-6 pt-3 text-sm text-red-400">
                            {{ errors.entries }}
                        </p>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm min-w-[640px]">
                                <thead class="text-xs text-text-secondary">
                                    <tr class="border-b border-card-background-separator">
                                        <th
                                            scope="col"
                                            class="py-2 pl-4 sm:pl-6 pr-2 text-left font-medium">
                                            Description
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 px-2 text-right font-medium w-24">
                                            Qty
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 px-2 text-right font-medium w-32">
                                            Unit price
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 px-2 text-right font-medium w-32">
                                            Amount
                                        </th>
                                        <th scope="col" class="py-2 pr-4 sm:pr-6 w-10">
                                            <span class="sr-only">Remove</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="form.lines.length === 0">
                                        <td
                                            colspan="5"
                                            class="py-8 text-center text-text-secondary">
                                            No lines yet. Add billable time or a line.
                                        </td>
                                    </tr>
                                    <tr
                                        v-for="(line, index) in form.lines"
                                        :key="line.key"
                                        class="border-b border-card-background-separator align-top"
                                        data-testid="invoice_line">
                                        <td class="py-2 pl-4 sm:pl-6 pr-2">
                                            <TextInput
                                                v-model="line.name"
                                                class="w-full"
                                                :aria-label="`Line ${index + 1} name`"
                                                placeholder="Service or product"
                                                :disabled="!contentEditable" />
                                            <p
                                                v-if="lineError(index, 'name')"
                                                class="mt-1 text-xs text-red-400">
                                                {{ lineError(index, 'name') }}
                                            </p>
                                            <TextareaInput
                                                v-model="line.description"
                                                class="mt-1.5 text-xs"
                                                :rows="1"
                                                :aria-label="`Line ${index + 1} details`"
                                                placeholder="Details (optional)"
                                                :disabled="!contentEditable" />
                                            <p
                                                v-if="line.time_entry_ids.length > 0"
                                                class="mt-1 inline-flex items-center gap-1 text-xs text-text-tertiary">
                                                <ClockIcon class="size-3.5" aria-hidden="true" />
                                                {{ line.time_entry_ids.length }} time
                                                {{
                                                    line.time_entry_ids.length === 1
                                                        ? 'entry'
                                                        : 'entries'
                                                }}
                                                <template v-if="line.seconds !== null">
                                                    ·
                                                    {{ formatHoursMinutes(line.seconds) }}
                                                    h</template
                                                >
                                            </p>
                                            <p
                                                v-if="lineError(index, 'time_entry_ids')"
                                                class="mt-1 text-xs text-red-400">
                                                {{ lineError(index, 'time_entry_ids') }}
                                            </p>
                                        </td>
                                        <td class="py-2 px-2">
                                            <TextInput
                                                v-model="line.quantity"
                                                type="number"
                                                min="0"
                                                step="any"
                                                class="w-full text-right tabular-nums"
                                                :aria-label="`Line ${index + 1} quantity`"
                                                :disabled="!contentEditable" />
                                            <p
                                                v-if="lineError(index, 'quantity')"
                                                class="mt-1 text-xs text-red-400">
                                                {{ lineError(index, 'quantity') }}
                                            </p>
                                        </td>
                                        <td class="py-2 px-2">
                                            <TextInput
                                                v-model="line.unit_price"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                class="w-full text-right tabular-nums"
                                                placeholder="0.00"
                                                :aria-label="`Line ${index + 1} unit price`"
                                                :disabled="!contentEditable" />
                                            <p
                                                v-if="lineError(index, 'unit_price')"
                                                class="mt-1 text-xs text-red-400">
                                                {{ lineError(index, 'unit_price') }}
                                            </p>
                                        </td>
                                        <td
                                            class="py-2 px-2 text-right tabular-nums text-text-primary font-medium pt-4">
                                            {{
                                                money(
                                                    lineTotal(
                                                        linesInCents[index]!.unit_price,
                                                        linesInCents[index]!.quantity
                                                    ),
                                                    currency
                                                )
                                            }}
                                        </td>
                                        <td class="py-2 pr-4 sm:pr-6 pt-3">
                                            <div
                                                v-if="contentEditable"
                                                class="flex flex-col items-center gap-0.5">
                                                <button
                                                    type="button"
                                                    class="rounded p-1 text-text-tertiary hover:text-text-primary hover:bg-card-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                    :aria-label="`Remove line ${index + 1}`"
                                                    @click="removeLine(index)">
                                                    <XMarkIcon class="size-4" />
                                                </button>
                                                <button
                                                    v-if="index > 0"
                                                    type="button"
                                                    class="rounded px-1 text-xs text-text-tertiary hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                    :aria-label="`Move line ${index + 1} up`"
                                                    @click="moveLine(index, -1)">
                                                    ↑
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    <!-- Payment and texts -->
                    <Card>
                        <div class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormField
                                id="invoice_payment_terms"
                                label="Payment terms"
                                :error="errors.payment_terms">
                                <TextareaInput
                                    id="invoice_payment_terms"
                                    v-model="form.payment_terms"
                                    :rows="2"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField id="invoice_notes" label="Notes" :error="errors.notes">
                                <TextareaInput
                                    id="invoice_notes"
                                    v-model="form.notes"
                                    :rows="2"
                                    :disabled="!contentEditable && !canEditAfterDraft" />
                            </FormField>
                            <FormField id="invoice_iban" label="IBAN" :error="errors.payment_iban">
                                <TextInput
                                    id="invoice_iban"
                                    v-model="form.payment_iban"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_layout"
                                label="PDF layout"
                                :error="errors.layout">
                                <NativeSelect
                                    id="invoice_layout"
                                    v-model="form.layout"
                                    :options="layoutOptions"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_footer"
                                label="Footer"
                                :error="errors.footer"
                                class="sm:col-span-2">
                                <TextareaInput
                                    id="invoice_footer"
                                    v-model="form.footer"
                                    :rows="2"
                                    :disabled="!contentEditable" />
                            </FormField>
                        </div>
                    </Card>

                    <!-- From -->
                    <Card>
                        <button
                            type="button"
                            class="w-full px-4 sm:px-6 py-3 flex justify-between items-center text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-lg"
                            :aria-expanded="showSeller"
                            aria-controls="invoice_seller"
                            @click="showSeller = !showSeller">
                            <span>
                                <span class="font-semibold text-text-primary">From</span>
                                <span class="block text-sm text-text-secondary">{{
                                    sellerSummary || 'Add your company details'
                                }}</span>
                            </span>
                            <span class="text-sm text-text-secondary">{{
                                showSeller ? 'Hide' : 'Show'
                            }}</span>
                        </button>
                        <p
                            v-if="errors.seller_name && !showSeller"
                            class="px-4 sm:px-6 pb-3 text-sm text-red-400">
                            {{ errors.seller_name }}
                        </p>
                        <div
                            v-show="showSeller"
                            id="invoice_seller"
                            class="px-4 sm:px-6 pb-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormField
                                id="invoice_logo"
                                label="Logo"
                                :error="errors.seller_logo"
                                class="sm:col-span-2">
                                <LogoInput
                                    id="invoice_logo"
                                    v-model="form.seller_logo"
                                    :current-url="logoUrl"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_name"
                                label="Company name"
                                :error="errors.seller_name"
                                class="sm:col-span-2">
                                <TextInput
                                    id="invoice_seller_name"
                                    v-model="form.seller_name"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_address_1"
                                label="Address"
                                :error="errors.seller_address_line_1"
                                class="sm:col-span-2">
                                <TextInput
                                    id="invoice_seller_address_1"
                                    v-model="form.seller_address_line_1"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_post_code"
                                label="Post code"
                                :error="errors.seller_address_post_code">
                                <TextInput
                                    id="invoice_seller_post_code"
                                    v-model="form.seller_address_post_code"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_city"
                                label="City"
                                :error="errors.seller_address_city">
                                <TextInput
                                    id="invoice_seller_city"
                                    v-model="form.seller_address_city"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_country"
                                label="Country"
                                :error="errors.seller_address_country">
                                <NativeSelect
                                    id="invoice_seller_country"
                                    v-model="form.seller_address_country"
                                    :options="countryOptions()"
                                    empty-label="No country"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_vatin"
                                label="VAT ID"
                                :error="errors.seller_vatin">
                                <TextInput
                                    id="invoice_seller_vatin"
                                    v-model="form.seller_vatin"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_email"
                                label="Email"
                                :error="errors.seller_email">
                                <TextInput
                                    id="invoice_seller_email"
                                    v-model="form.seller_email"
                                    type="email"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                            <FormField
                                id="invoice_seller_phone"
                                label="Phone"
                                :error="errors.seller_phone">
                                <TextInput
                                    id="invoice_seller_phone"
                                    v-model="form.seller_phone"
                                    type="tel"
                                    class="w-full"
                                    :disabled="!contentEditable" />
                            </FormField>
                        </div>
                    </Card>
                </div>

                <!-- Summary -->
                <aside class="xl:sticky xl:top-4 space-y-4" aria-label="Invoice summary">
                    <Card>
                        <div class="p-4 sm:p-5 space-y-4">
                            <h2 class="font-semibold text-text-primary">Summary</h2>
                            <div class="grid grid-cols-2 gap-3">
                                <FormField
                                    id="invoice_tax_rate"
                                    label="Tax (%)"
                                    :error="errors.tax_rate">
                                    <TextInput
                                        id="invoice_tax_rate"
                                        v-model="form.tax_rate"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        class="w-full"
                                        placeholder="0"
                                        :disabled="!contentEditable || form.is_eu_reverse_charge" />
                                </FormField>
                                <FormField
                                    id="invoice_discount"
                                    label="Discount"
                                    :error="errors.discount_amount">
                                    <div class="flex">
                                        <TextInput
                                            id="invoice_discount"
                                            v-model="form.discount_amount"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            class="w-full rounded-r-none"
                                            placeholder="0"
                                            :disabled="!contentEditable" />
                                        <select
                                            v-model="form.discount_type"
                                            aria-label="Discount type"
                                            class="h-9 rounded-r-md border border-l-0 border-input-border bg-input-background px-2 text-sm text-text-primary focus:ring-2 focus:ring-ring disabled:opacity-50"
                                            :disabled="!contentEditable">
                                            <option value="fixed">{{ currency }}</option>
                                            <option value="percentage">%</option>
                                        </select>
                                    </div>
                                </FormField>
                            </div>
                            <label class="flex items-center gap-2 text-sm text-text-primary">
                                <input
                                    v-model="form.is_eu_reverse_charge"
                                    type="checkbox"
                                    class="rounded border-input-border bg-input-background text-accent-500 focus:ring-ring"
                                    :disabled="!contentEditable" />
                                EU reverse charge (no tax)
                            </label>
                            <dl
                                class="text-sm space-y-1.5 border-t border-card-background-separator pt-4 tabular-nums">
                                <div class="flex justify-between">
                                    <dt class="text-text-secondary">Subtotal</dt>
                                    <dd class="text-text-primary">
                                        {{ money(totals.subtotal, currency) }}
                                    </dd>
                                </div>
                                <div v-if="totals.discountTotal > 0" class="flex justify-between">
                                    <dt class="text-text-secondary">
                                        Discount<template
                                            v-if="form.discount_type === 'percentage'">
                                            ({{
                                                formatPercent(
                                                    inputToPercent(form.discount_amount) ?? 0
                                                )
                                            }})</template
                                        >
                                    </dt>
                                    <dd class="text-text-primary">
                                        −{{ money(totals.discountTotal, currency) }}
                                    </dd>
                                </div>
                                <div class="flex justify-between">
                                    <dt class="text-text-secondary">
                                        Tax ({{
                                            form.is_eu_reverse_charge
                                                ? '0%'
                                                : formatPercent(inputToPercent(form.tax_rate) ?? 0)
                                        }})
                                    </dt>
                                    <dd class="text-text-primary">
                                        {{ money(totals.taxTotal, currency) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex justify-between border-t border-card-background-separator pt-2 mt-2 text-base font-semibold">
                                    <dt class="text-text-primary">Total</dt>
                                    <dd class="text-text-primary" data-testid="invoice_total">
                                        {{ money(totals.total, currency) }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </Card>

                    <Card v-if="!isNew && invoice && can.updateInvoices()">
                        <div class="p-4 sm:p-5 space-y-3">
                            <h2 class="font-semibold text-text-primary">Status</h2>
                            <p class="text-sm text-text-secondary">
                                <template v-if="status === 'draft'"
                                    >Drafts can be changed freely. Mark it as sent once it is
                                    out.</template
                                >
                                <template v-else-if="status === 'sent'"
                                    >Waiting for payment.</template
                                >
                                <template v-else-if="status === 'paid'"
                                    >Paid. You can set it back to sent if needed.</template
                                >
                                <template v-else>Cancelled invoices can't change anymore.</template>
                            </p>
                            <FormField
                                v-if="status === 'paid'"
                                id="invoice_paid_date"
                                label="Paid on"
                                :error="errors.paid_date">
                                <DateInput v-model="form.paid_date" />
                            </FormField>
                            <div class="flex flex-col gap-2">
                                <SecondaryButton
                                    v-if="status === 'draft'"
                                    :icon="PaperAirplaneIcon"
                                    class="justify-center"
                                    :disabled="saving"
                                    @click="changeStatus('sent')">
                                    Mark as sent
                                </SecondaryButton>
                                <SecondaryButton
                                    v-if="status === 'draft' || status === 'sent'"
                                    :icon="CheckCircleIcon"
                                    class="justify-center"
                                    :disabled="saving"
                                    @click="changeStatus('paid')">
                                    Mark as paid
                                </SecondaryButton>
                                <SecondaryButton
                                    v-if="status === 'paid'"
                                    :icon="PaperAirplaneIcon"
                                    class="justify-center"
                                    :disabled="saving"
                                    @click="changeStatus('sent')">
                                    Mark as {{ statusLabels.sent.toLowerCase() }} (unpaid)
                                </SecondaryButton>
                                <SecondaryButton
                                    v-if="status === 'draft' || status === 'sent'"
                                    :icon="XCircleIcon"
                                    class="justify-center"
                                    :disabled="saving"
                                    @click="showCancel = true">
                                    Cancel invoice
                                </SecondaryButton>
                                <SecondaryButton
                                    v-if="status === 'draft' && can.deleteInvoices()"
                                    :icon="TrashIcon"
                                    class="justify-center text-destructive"
                                    :disabled="saving"
                                    @click="showDelete = true">
                                    Delete draft
                                </SecondaryButton>
                            </div>
                        </div>
                    </Card>
                </aside>
            </div>
        </MainContainer>

        <BillableTimeModal
            v-model:show="showBillableTime"
            :client-id="selectedRecipient?.client_id ?? null"
            :recipient-name="selectedRecipient?.name ?? null"
            :currency="currency"
            :period-start="form?.billing_period_start ?? null"
            :period-end="form?.billing_period_end ?? null"
            :used-time-entry-ids="usedTimeEntryIds"
            @add="addBillableTime"></BillableTimeModal>
        <RecipientModal
            v-model:show="showRecipientModal"
            :recipient="null"
            @saved="onRecipientCreated"></RecipientModal>
        <ConfirmDialog
            v-model:show="showDelete"
            title="Delete draft?"
            confirm-label="Delete draft"
            danger
            @confirm="confirmDelete">
            The draft is deleted and its time entries become billable again.
        </ConfirmDialog>
        <ConfirmDialog
            v-model:show="showCancel"
            title="Cancel invoice?"
            confirm-label="Cancel invoice"
            danger
            @confirm="changeStatus('cancelled')">
            The invoice keeps its number but is marked as cancelled, and its time entries become
            billable again. This can't be undone.
        </ConfirmDialog>
    </InvoicingShell>
</template>
