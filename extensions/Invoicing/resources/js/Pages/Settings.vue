<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import TextareaInput from '@/packages/ui/src/Input/TextareaInput.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import Card from '@/Components/Common/Card.vue';
import { useQueryClient } from '@tanstack/vue-query';
import { getCurrentOrganizationId } from '@/utils/useUser';
import InvoicingShell from '../Components/InvoicingShell.vue';
import FormField from '../Components/FormField.vue';
import NativeSelect from '../Components/NativeSelect.vue';
import LogoInput from '../Components/LogoInput.vue';
import {
    invoicingApi,
    type InvoiceLayout,
    type InvoiceSettings,
    type InvoiceSettingsBody,
} from '../lib/api';
import { organizationId, useInvoiceSettingsQuery } from '../lib/queries';
import { countryOptions } from '../lib/regions';
import { inputToPercent, percentToInput } from '../lib/format';
import { submitForm, type FieldErrors } from '../lib/errors';
import { invoicingPermissions as can } from '../lib/permissions';

const { settings, isLoading, isError } = useInvoiceSettingsQuery();
const queryClient = useQueryClient();

interface Form {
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
    tax_rate_default: number | null;
    due_days_default: number | null;
    payment_iban_default: string;
    payment_terms_default: string;
    notes_default: string;
    footer_default: string;
    reference_format: string;
    layout_default: string | null;
    logo: string | null | undefined;
}

const form = ref<Form | null>(null);
const errors = ref<FieldErrors>({});
const saving = ref(false);

function fromSettings(value: InvoiceSettings): Form {
    return {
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
        tax_rate_default: percentToInput(value.tax_rate_default),
        due_days_default: value.due_days_default,
        payment_iban_default: value.payment_iban_default ?? '',
        payment_terms_default: value.payment_terms_default ?? '',
        notes_default: value.notes_default ?? '',
        footer_default: value.footer_default ?? '',
        reference_format: value.reference_format,
        layout_default: value.layout_default,
        logo: undefined,
    };
}

watch(
    settings,
    (value) => {
        if (value && form.value === null) {
            form.value = fromSettings(value);
        }
    },
    { immediate: true }
);

const readOnly = computed(() => !can.updateSettings());

function nullable(value: string): string | null {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
}

async function save() {
    if (!form.value || saving.value) {
        return;
    }
    const value = form.value;
    const body: InvoiceSettingsBody = {
        seller_name: nullable(value.seller_name),
        seller_vatin: nullable(value.seller_vatin),
        seller_address_line_1: nullable(value.seller_address_line_1),
        seller_address_line_2: nullable(value.seller_address_line_2),
        seller_address_line_3: nullable(value.seller_address_line_3),
        seller_address_post_code: nullable(value.seller_address_post_code),
        seller_address_city: nullable(value.seller_address_city),
        seller_address_country: value.seller_address_country,
        seller_phone: nullable(value.seller_phone),
        seller_email: nullable(value.seller_email),
        tax_rate_default: inputToPercent(value.tax_rate_default),
        due_days_default:
            value.due_days_default === null || String(value.due_days_default) === ''
                ? null
                : Number(value.due_days_default),
        payment_iban_default: nullable(value.payment_iban_default),
        payment_terms_default: nullable(value.payment_terms_default),
        notes_default: nullable(value.notes_default),
        footer_default: nullable(value.footer_default),
        reference_format: value.reference_format.trim(),
        layout_default: value.layout_default as InvoiceLayout | null,
    };
    if (value.logo !== undefined) {
        body.logo = value.logo;
    }
    saving.value = true;
    const saved = await submitForm(
        () => invoicingApi.updateSettings(organizationId(), body),
        errors,
        'Invoice settings saved'
    );
    saving.value = false;
    if (saved) {
        queryClient.setQueryData(['invoice-settings', getCurrentOrganizationId()], saved);
        form.value = fromSettings(saved);
    }
}

const layoutOptions = [
    { value: 'classic', label: 'Classic – large header, roomy lines' },
    { value: 'compact', label: 'Compact – smaller type, more lines per page' },
];
</script>

<template>
    <InvoicingShell title="Invoice Settings">
        <MainContainer class="invoicing-form py-6 sm:py-8">
            <p v-if="isLoading" class="text-text-secondary">Loading settings…</p>
            <p v-else-if="isError" class="text-text-secondary">
                The settings could not be loaded. Please reload the page.
            </p>
            <form
                v-else-if="form"
                class="space-y-6 max-w-4xl"
                data-testid="invoice_settings_form"
                @submit.prevent="save">
                <section
                    class="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:gap-8"
                    aria-labelledby="settings_company">
                    <div>
                        <h2 id="settings_company" class="text-text-primary font-semibold">
                            Your company
                        </h2>
                        <p class="text-sm text-text-secondary mt-1">
                            Shown as the sender on every new invoice.
                        </p>
                    </div>
                    <Card class="lg:col-span-2">
                        <div class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormField
                                id="seller_logo"
                                label="Logo"
                                :error="errors.logo"
                                class="sm:col-span-2">
                                <LogoInput
                                    id="seller_logo"
                                    v-model="form.logo"
                                    :current-url="settings?.logo_url ?? null"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_name"
                                label="Company name"
                                :error="errors.seller_name"
                                class="sm:col-span-2">
                                <TextInput
                                    id="seller_name"
                                    v-model="form.seller_name"
                                    class="w-full"
                                    :disabled="readOnly"
                                    autocomplete="organization" />
                            </FormField>
                            <FormField
                                id="seller_address_1"
                                label="Address"
                                :error="errors.seller_address_line_1"
                                class="sm:col-span-2">
                                <TextInput
                                    id="seller_address_1"
                                    v-model="form.seller_address_line_1"
                                    class="w-full"
                                    :disabled="readOnly"
                                    placeholder="Street and number" />
                            </FormField>
                            <FormField
                                id="seller_address_2"
                                label="Address line 2"
                                :error="errors.seller_address_line_2">
                                <TextInput
                                    id="seller_address_2"
                                    v-model="form.seller_address_line_2"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_address_3"
                                label="Address line 3"
                                :error="errors.seller_address_line_3">
                                <TextInput
                                    id="seller_address_3"
                                    v-model="form.seller_address_line_3"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_post_code"
                                label="Post code"
                                :error="errors.seller_address_post_code">
                                <TextInput
                                    id="seller_post_code"
                                    v-model="form.seller_address_post_code"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_city"
                                label="City"
                                :error="errors.seller_address_city">
                                <TextInput
                                    id="seller_city"
                                    v-model="form.seller_address_city"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_country"
                                label="Country"
                                :error="errors.seller_address_country">
                                <NativeSelect
                                    id="seller_country"
                                    v-model="form.seller_address_country"
                                    :options="countryOptions()"
                                    empty-label="No country"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="seller_vatin"
                                label="VAT ID"
                                :error="errors.seller_vatin">
                                <TextInput
                                    id="seller_vatin"
                                    v-model="form.seller_vatin"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField id="seller_email" label="Email" :error="errors.seller_email">
                                <TextInput
                                    id="seller_email"
                                    v-model="form.seller_email"
                                    type="email"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField id="seller_phone" label="Phone" :error="errors.seller_phone">
                                <TextInput
                                    id="seller_phone"
                                    v-model="form.seller_phone"
                                    type="tel"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                        </div>
                    </Card>
                </section>

                <section
                    class="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:gap-8"
                    aria-labelledby="settings_defaults">
                    <div>
                        <h2 id="settings_defaults" class="text-text-primary font-semibold">
                            Invoice defaults
                        </h2>
                        <p class="text-sm text-text-secondary mt-1">
                            Used for new invoices. A recipient's own invoice template wins over
                            these values.
                        </p>
                    </div>
                    <Card class="lg:col-span-2">
                        <div class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormField
                                id="default_tax_rate"
                                label="Tax rate (%)"
                                :error="errors.tax_rate_default">
                                <TextInput
                                    id="default_tax_rate"
                                    v-model="form.tax_rate_default"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="w-full"
                                    :disabled="readOnly"
                                    placeholder="0" />
                            </FormField>
                            <FormField
                                id="default_due_days"
                                label="Due after (days)"
                                :error="errors.due_days_default"
                                hint="Empty: no due date">
                                <TextInput
                                    id="default_due_days"
                                    v-model="form.due_days_default"
                                    type="number"
                                    min="0"
                                    max="3650"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="default_layout"
                                label="PDF layout"
                                :error="errors.layout_default"
                                class="sm:col-span-2">
                                <NativeSelect
                                    id="default_layout"
                                    v-model="form.layout_default"
                                    :options="layoutOptions"
                                    empty-label="Classic (default)"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="default_iban"
                                label="IBAN"
                                :error="errors.payment_iban_default"
                                class="sm:col-span-2">
                                <TextInput
                                    id="default_iban"
                                    v-model="form.payment_iban_default"
                                    class="w-full"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="default_payment_terms"
                                label="Payment terms"
                                :error="errors.payment_terms_default"
                                class="sm:col-span-2">
                                <TextareaInput
                                    id="default_payment_terms"
                                    v-model="form.payment_terms_default"
                                    :rows="2"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="default_notes"
                                label="Notes"
                                :error="errors.notes_default"
                                class="sm:col-span-2">
                                <TextareaInput
                                    id="default_notes"
                                    v-model="form.notes_default"
                                    :rows="2"
                                    :disabled="readOnly" />
                            </FormField>
                            <FormField
                                id="default_footer"
                                label="Footer"
                                :error="errors.footer_default"
                                class="sm:col-span-2">
                                <TextareaInput
                                    id="default_footer"
                                    v-model="form.footer_default"
                                    :rows="2"
                                    :disabled="readOnly"
                                    placeholder="e.g. register number, bank details, managing director" />
                            </FormField>
                        </div>
                    </Card>
                </section>

                <section
                    class="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:gap-8"
                    aria-labelledby="settings_numbering">
                    <div>
                        <h2 id="settings_numbering" class="text-text-primary font-semibold">
                            Numbering
                        </h2>
                        <p class="text-sm text-text-secondary mt-1">
                            Placeholders: <code>{YYYY}</code>, <code>{YY}</code> and one
                            <code>{SEQ:n}</code> (n digits). The counter restarts every year.
                        </p>
                    </div>
                    <Card class="lg:col-span-2">
                        <div class="p-4 sm:p-6">
                            <FormField
                                id="reference_format"
                                label="Invoice number format"
                                :error="errors.reference_format"
                                :hint="
                                    settings ? `Next number: ${settings.next_reference}` : undefined
                                ">
                                <TextInput
                                    id="reference_format"
                                    v-model="form.reference_format"
                                    class="w-full font-mono"
                                    :disabled="readOnly" />
                            </FormField>
                        </div>
                    </Card>
                </section>

                <div v-if="!readOnly" class="flex justify-end">
                    <PrimaryButton
                        :loading="saving"
                        :disabled="saving"
                        data-testid="invoice_settings_save"
                        >Save settings</PrimaryButton
                    >
                </div>
            </form>
        </MainContainer>
    </InvoicingShell>
</template>
