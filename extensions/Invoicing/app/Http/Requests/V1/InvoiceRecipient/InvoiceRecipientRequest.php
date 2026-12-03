<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\InvoiceRecipient;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Client;
use App\Models\Organization;
use App\Rules\Base64ImageRule;
use App\Rules\CurrencyRule;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Rules\CountryCodeRule;
use Extensions\Invoicing\App\Rules\ReferenceFormatRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * Used to create, update and duplicate invoice recipients.
 *
 * @property Organization $organization Organization from model binding
 */
class InvoiceRecipientRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The `*_default` fields, `logo`, `layout_default` and `reference_format` form the invoice template of the
     * recipient: new invoices of the recipient take omitted fields from it before falling back to the invoice settings.
     *
     * @return array<string, array<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            // VAT identification number
            'vatin' => ['nullable', 'string', 'max:255'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'address_line_3' => ['nullable', 'string', 'max:255'],
            'address_post_code' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            // ISO 3166-1 alpha-2 country code (example: DE)
            'address_country' => ['nullable', 'string', new CountryCodeRule],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'is_archived' => ['boolean'],
            // Client of the organization this recipient belongs to (used to suggest the recipient)
            'client_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Client::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Client> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Template: currency of new invoices (ISO 4217, example: EUR)
            'currency_default' => ['sometimes', 'nullable', 'string', new CurrencyRule],
            // Template: number of days between the invoice date and the due date
            'due_days_default' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            // Template: tax rate in hundredths of a percent (2000 = 20.00%)
            'tax_rate_default' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'payment_iban_default' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payment_terms_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'footer_default' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Template: PDF layout of new invoices
            'layout_default' => ['sometimes', 'nullable', Rule::enum(InvoiceLayout::class)],
            // Template: reference format of new invoices (shares the yearly sequence of the organization), placeholders: {YYYY}, {YY}, {SEQ:n}
            'reference_format' => ['sometimes', 'nullable', 'string', 'max:255', new ReferenceFormatRule],
            // Template: seller logo of new invoices as base64 encoded image (jpg or png, max 1 MB), null removes the logo
            'logo' => ['sometimes', 'nullable', 'string', new Base64ImageRule],
        ];
    }

    public function getIsArchived(): bool
    {
        assert($this->has('is_archived'));

        return (bool) $this->input('is_archived');
    }
}
