<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { LockClosedIcon } from '@heroicons/vue/20/solid';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import TextareaInput from '@/packages/ui/src/Input/TextareaInput.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import { useClientsQuery } from '@/utils/useClientsQuery';
import FormField from './FormField.vue';
import NativeSelect from './NativeSelect.vue';
import LogoInput from './LogoInput.vue';
import {
    invoicingApi,
    type InvoiceLayout,
    type InvoiceRecipient,
    type InvoiceRecipientBody,
} from '../lib/api';
import { countryOptions, currencyOptions } from '../lib/regions';
import { inputToPercent, percentToInput } from '../lib/format';
import { submitForm, type FieldErrors } from '../lib/errors';
import { organizationId, useInvoiceSettingsQuery, useInvoicingMutations } from '../lib/queries';

const show = defineModel<boolean>('show', { default: false });

const props = defineProps<{
    /** Recipient to edit; null creates a new one */
    recipient: InvoiceRecipient | null;
    /** Preselected client for new recipients */
    clientId?: string | null;
}>();

const emit = defineEmits<{
    saved: [recipient: InvoiceRecipient];
}>();

const { clients } = useClientsQuery();
const { settings } = useInvoiceSettingsQuery();
const { invalidateRecipients } = useInvoicingMutations();

interface Form {
    name: string;
    email: string;
    phone: string;
    vatin: string;
    address_line_1: string;
    address_line_2: string;
    address_line_3: string;
    address_post_code: string;
    address_city: string;
    address_country: string | null;
    client_id: string | null;
    currency_default: string | null;
    due_days_default: number | null;
    tax_rate_default: number | null;
    payment_iban_default: string;
    payment_terms_default: string;
    notes_default: string;
    footer_default: string;
    layout_default: string | null;
    reference_format: string;
    logo: string | null | undefined;
}

function emptyForm(): Form {
    return {
        name: '',
        email: '',
        phone: '',
        vatin: '',
        address_line_1: '',
        address_line_2: '',
        address_line_3: '',
        address_post_code: '',
        address_city: '',
        address_country: null,
        client_id: props.clientId ?? null,
        currency_default: null,
        due_days_default: null,
        tax_rate_default: null,
        payment_iban_default: '',
        payment_terms_default: '',
        notes_default: '',
        footer_default: '',
        layout_default: null,
        reference_format: '',
        logo: undefined,
    };
}

function formFromRecipient(recipient: InvoiceRecipient): Form {
    return {
        name: recipient.name,
        email: recipient.email ?? '',
        phone: recipient.phone ?? '',
        vatin: recipient.vatin ?? '',
        address_line_1: recipient.address_line_1 ?? '',
        address_line_2: recipient.address_line_2 ?? '',
        address_line_3: recipient.address_line_3 ?? '',
        address_post_code: recipient.address_post_code ?? '',
        address_city: recipient.address_city ?? '',
        address_country: recipient.address_country,
        client_id: recipient.client_id,
        currency_default: recipient.currency_default,
        due_days_default: recipient.due_days_default,
        tax_rate_default: percentToInput(recipient.tax_rate_default),
        payment_iban_default: recipient.payment_iban_default ?? '',
        payment_terms_default: recipient.payment_terms_default ?? '',
        notes_default: recipient.notes_default ?? '',
        footer_default: recipient.footer_default ?? '',
        layout_default: recipient.layout_default,
        reference_format: recipient.reference_format ?? '',
        logo: undefined,
    };
}

const form = ref<Form>(emptyForm());
const errors = ref<FieldErrors>({});
const saving = ref(false);
const section = ref<'details' | 'template'>('details');

watch(show, (visible) => {
    if (visible) {
        form.value = props.recipient ? formFromRecipient(props.recipient) : emptyForm();
        errors.value = {};
        section.value = 'details';
    }
});

const locked = computed(() => props.recipient?.has_non_draft_invoices === true);

const clientOptions = computed(() =>
    clients.value
        .filter((client) => !client.is_archived || client.id === form.value.client_id)
        .map((client) => ({ value: client.id, label: client.name }))
);

const layoutOptions = computed(() => {
    const fallback = settings.value?.layout_default === 'compact' ? 'Compact' : 'Classic';
    return {
        empty: `Organization default (${fallback})`,
        options: [
            { value: 'classic', label: 'Classic' },
            { value: 'compact', label: 'Compact' },
        ],
    };
});

function nullable(value: string): string | null {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
}

function body(): InvoiceRecipientBody {
    const value = form.value;
    const result: InvoiceRecipientBody = {
        name: value.name.trim(),
        email: nullable(value.email),
        phone: nullable(value.phone),
        vatin: nullable(value.vatin),
        address_line_1: nullable(value.address_line_1),
        address_line_2: nullable(value.address_line_2),
        address_line_3: nullable(value.address_line_3),
        address_post_code: nullable(value.address_post_code),
        address_city: nullable(value.address_city),
        address_country: value.address_country,
        client_id: value.client_id,
        currency_default: value.currency_default,
        due_days_default:
            value.due_days_default === null || String(value.due_days_default) === ''
                ? null
                : Number(value.due_days_default),
        tax_rate_default: inputToPercent(value.tax_rate_default),
        payment_iban_default: nullable(value.payment_iban_default),
        payment_terms_default: nullable(value.payment_terms_default),
        notes_default: nullable(value.notes_default),
        footer_default: nullable(value.footer_default),
        layout_default: value.layout_default as InvoiceLayout | null,
        reference_format: nullable(value.reference_format),
    };
    if (value.logo !== undefined) {
        result.logo = value.logo;
    }
    if (locked.value && props.recipient) {
        // Note: The billing details of locked recipients can't change; only send what may change
        for (const field of [
            'email',
            'phone',
            'vatin',
            'address_line_1',
            'address_line_2',
            'address_line_3',
            'address_post_code',
            'address_city',
            'address_country',
        ] as const) {
            delete result[field];
        }
        result.name = props.recipient.name;
    }
    return result;
}

const templateFields = [
    'currency_default',
    'due_days_default',
    'tax_rate_default',
    'payment_iban_default',
    'payment_terms_default',
    'notes_default',
    'footer_default',
    'layout_default',
    'reference_format',
    'logo',
];

async function submit() {
    if (saving.value) {
        return;
    }
    saving.value = true;
    const recipient = await submitForm(
        () =>
            props.recipient
                ? invoicingApi.updateRecipient(organizationId(), props.recipient.id, body())
                : invoicingApi.createRecipient(organizationId(), body()),
        errors,
        props.recipient ? 'Recipient saved' : 'Recipient created'
    );
    saving.value = false;
    if (recipient === null) {
        if (Object.keys(errors.value).some((field) => templateFields.includes(field))) {
            section.value = Object.keys(errors.value).some(
                (field) => !templateFields.includes(field)
            )
                ? 'details'
                : 'template';
        }
        return;
    }
    await invalidateRecipients();
    emit('saved', recipient);
    show.value = false;
}

const sectionButtonClass =
    'rounded-md px-2.5 border py-1 text-xs sm:text-sm font-medium text-text-tertiary hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-tab-background data-[state=active]:border-input-border data-[state=active]:text-text-primary border-tab-border';
</script>

<template>
    <DialogModal :show="show" max-width="2xl" closeable @close="show = false" @submit="submit">
        <template #title>{{ props.recipient ? 'Edit recipient' : 'New recipient' }}</template>
        <template #content>
            <div role="tablist" aria-label="Recipient sections" class="flex gap-1 mb-5">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="section === 'details'"
                    :data-state="section === 'details' ? 'active' : 'inactive'"
                    :class="sectionButtonClass"
                    @click="section = 'details'">
                    Billing details
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="section === 'template'"
                    :data-state="section === 'template' ? 'active' : 'inactive'"
                    :class="sectionButtonClass"
                    data-testid="recipient_template_tab"
                    @click="section = 'template'">
                    Invoice template
                </button>
            </div>

            <div v-show="section === 'details'" class="invoicing-form space-y-4">
                <p
                    v-if="locked"
                    class="flex items-start gap-2 rounded-md border border-card-border bg-card-background p-3 text-sm">
                    <LockClosedIcon
                        class="size-4 mt-0.5 shrink-0 text-icon-default"
                        aria-hidden="true" />
                    <span>
                        This recipient is on invoices that were sent, so its billing details are
                        locked. You can still change the client link and the invoice template, or
                        duplicate the recipient to bill a new address.
                    </span>
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <FormField
                        id="recipient_name"
                        label="Name"
                        :error="errors.name"
                        class="sm:col-span-2">
                        <TextInput
                            id="recipient_name"
                            v-model="form.name"
                            class="w-full"
                            required
                            :disabled="locked"
                            autocomplete="organization"
                            placeholder="Company or person" />
                    </FormField>
                    <FormField id="recipient_email" label="Email" :error="errors.email">
                        <TextInput
                            id="recipient_email"
                            v-model="form.email"
                            type="email"
                            class="w-full"
                            :disabled="locked" />
                    </FormField>
                    <FormField id="recipient_phone" label="Phone" :error="errors.phone">
                        <TextInput
                            id="recipient_phone"
                            v-model="form.phone"
                            type="tel"
                            class="w-full"
                            :disabled="locked" />
                    </FormField>
                    <FormField
                        id="recipient_address_1"
                        label="Address"
                        :error="errors.address_line_1"
                        class="sm:col-span-2">
                        <TextInput
                            id="recipient_address_1"
                            v-model="form.address_line_1"
                            class="w-full"
                            :disabled="locked"
                            placeholder="Street and number" />
                    </FormField>
                    <FormField
                        id="recipient_address_2"
                        label="Address line 2"
                        :error="errors.address_line_2">
                        <TextInput
                            id="recipient_address_2"
                            v-model="form.address_line_2"
                            class="w-full"
                            :disabled="locked" />
                    </FormField>
                    <FormField
                        id="recipient_address_3"
                        label="Address line 3"
                        :error="errors.address_line_3">
                        <TextInput
                            id="recipient_address_3"
                            v-model="form.address_line_3"
                            class="w-full"
                            :disabled="locked" />
                    </FormField>
                    <FormField
                        id="recipient_post_code"
                        label="Post code"
                        :error="errors.address_post_code">
                        <TextInput
                            id="recipient_post_code"
                            v-model="form.address_post_code"
                            class="w-full"
                            :disabled="locked"
                            autocomplete="postal-code" />
                    </FormField>
                    <FormField id="recipient_city" label="City" :error="errors.address_city">
                        <TextInput
                            id="recipient_city"
                            v-model="form.address_city"
                            class="w-full"
                            :disabled="locked" />
                    </FormField>
                    <FormField
                        id="recipient_country"
                        label="Country"
                        :error="errors.address_country">
                        <NativeSelect
                            id="recipient_country"
                            v-model="form.address_country"
                            :options="countryOptions()"
                            empty-label="No country"
                            :disabled="locked" />
                    </FormField>
                    <FormField id="recipient_vatin" label="VAT ID" :error="errors.vatin">
                        <TextInput
                            id="recipient_vatin"
                            v-model="form.vatin"
                            class="w-full"
                            :disabled="locked"
                            placeholder="e.g. DE123456789" />
                    </FormField>
                    <FormField
                        id="recipient_client"
                        label="Client"
                        :error="errors.client_id"
                        hint="Billable time of this client is offered when you create an invoice for this recipient."
                        class="sm:col-span-2">
                        <NativeSelect
                            id="recipient_client"
                            v-model="form.client_id"
                            :options="clientOptions"
                            empty-label="No client" />
                    </FormField>
                </div>
            </div>

            <div
                v-show="section === 'template'"
                class="invoicing-form space-y-4"
                data-testid="recipient_template">
                <p class="text-sm text-text-secondary">
                    New invoices for this recipient start with these values. Empty fields use the
                    defaults from the invoice settings.
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <FormField
                        id="template_currency"
                        label="Currency"
                        :error="errors.currency_default">
                        <NativeSelect
                            id="template_currency"
                            v-model="form.currency_default"
                            :options="currencyOptions()"
                            empty-label="Organization currency" />
                    </FormField>
                    <FormField
                        id="template_due_days"
                        label="Due after (days)"
                        :error="errors.due_days_default">
                        <TextInput
                            id="template_due_days"
                            v-model="form.due_days_default"
                            type="number"
                            min="0"
                            max="3650"
                            class="w-full"
                            :placeholder="
                                settings?.due_days_default != null
                                    ? `Default: ${settings.due_days_default}`
                                    : 'No due date'
                            " />
                    </FormField>
                    <FormField
                        id="template_tax_rate"
                        label="Tax rate (%)"
                        :error="errors.tax_rate_default">
                        <TextInput
                            id="template_tax_rate"
                            v-model="form.tax_rate_default"
                            type="number"
                            min="0"
                            step="0.01"
                            class="w-full"
                            :placeholder="
                                settings?.tax_rate_default != null
                                    ? `Default: ${settings.tax_rate_default / 100}`
                                    : 'Default: 0'
                            " />
                    </FormField>
                    <FormField
                        id="template_layout"
                        label="PDF layout"
                        :error="errors.layout_default">
                        <NativeSelect
                            id="template_layout"
                            v-model="form.layout_default"
                            :options="layoutOptions.options"
                            :empty-label="layoutOptions.empty" />
                    </FormField>
                    <FormField
                        id="template_reference_format"
                        label="Number format"
                        :error="errors.reference_format"
                        hint="Shares the yearly counter, e.g. ACME-{YYYY}-{SEQ:3}"
                        class="sm:col-span-2">
                        <TextInput
                            id="template_reference_format"
                            v-model="form.reference_format"
                            class="w-full font-mono"
                            :placeholder="settings?.reference_format ?? '{YYYY}-{SEQ:4}'" />
                    </FormField>
                    <FormField
                        id="template_iban"
                        label="IBAN"
                        :error="errors.payment_iban_default"
                        class="sm:col-span-3">
                        <TextInput
                            id="template_iban"
                            v-model="form.payment_iban_default"
                            class="w-full"
                            :placeholder="settings?.payment_iban_default ?? ''" />
                    </FormField>
                    <FormField
                        id="template_payment_terms"
                        label="Payment terms"
                        :error="errors.payment_terms_default"
                        class="sm:col-span-3">
                        <TextareaInput
                            id="template_payment_terms"
                            v-model="form.payment_terms_default"
                            :rows="2"
                            :placeholder="
                                settings?.payment_terms_default ??
                                'e.g. Payable within 30 days without deduction.'
                            " />
                    </FormField>
                    <FormField
                        id="template_notes"
                        label="Notes"
                        :error="errors.notes_default"
                        class="sm:col-span-3">
                        <TextareaInput
                            id="template_notes"
                            v-model="form.notes_default"
                            :rows="2"
                            :placeholder="settings?.notes_default ?? ''" />
                    </FormField>
                    <FormField
                        id="template_footer"
                        label="Footer"
                        :error="errors.footer_default"
                        class="sm:col-span-3">
                        <TextareaInput
                            id="template_footer"
                            v-model="form.footer_default"
                            :rows="2"
                            :placeholder="settings?.footer_default ?? ''" />
                    </FormField>
                    <FormField
                        id="template_logo"
                        label="Logo"
                        :error="errors.logo"
                        class="sm:col-span-3">
                        <LogoInput
                            id="template_logo"
                            v-model="form.logo"
                            :current-url="props.recipient?.logo_url ?? null"
                            empty-text="Uses the logo from the invoice settings." />
                    </FormField>
                </div>
            </div>
        </template>
        <template #footer>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <PrimaryButton
                class="ms-3"
                :loading="saving"
                :disabled="saving"
                data-testid="recipient_save"
                @click.prevent="submit">
                {{ props.recipient ? 'Save recipient' : 'Create recipient' }}
            </PrimaryButton>
        </template>
    </DialogModal>
</template>
