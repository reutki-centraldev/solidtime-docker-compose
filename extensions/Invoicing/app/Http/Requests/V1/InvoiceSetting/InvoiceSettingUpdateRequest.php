<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\InvoiceSetting;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Organization;
use App\Rules\Base64ImageRule;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Rules\CountryCodeRule;
use Extensions\Invoicing\App\Rules\ReferenceFormatRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * @property Organization $organization Organization from model binding
 */
class InvoiceSettingUpdateRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'seller_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_vatin' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_address_line_1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_address_line_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_address_line_3' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_address_post_code' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_address_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            // ISO 3166-1 alpha-2 country code (example: AT)
            'seller_address_country' => ['sometimes', 'nullable', 'string', new CountryCodeRule],
            'seller_phone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'footer_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Default tax rate in hundredths of a percent (2000 = 20.00%)
            'tax_rate_default' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'e_invoicing_enabled' => ['sometimes', 'boolean'],
            // Logo as base64 encoded image (jpg or png, max 1 MB), null removes the logo
            'logo' => ['sometimes', 'nullable', 'string', new Base64ImageRule],
            'payment_iban_default' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payment_terms_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Default number of days between the invoice date and the due date
            'due_days_default' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            // Format of new invoice references, placeholders: {YYYY}, {YY}, {SEQ:n} (example: RE-{YYYY}-{SEQ:4})
            'reference_format' => ['sometimes', 'string', 'max:255', new ReferenceFormatRule],
            // Default PDF layout of new invoices (null: classic)
            'layout_default' => ['sometimes', 'nullable', Rule::enum(InvoiceLayout::class)],
        ];
    }
}
