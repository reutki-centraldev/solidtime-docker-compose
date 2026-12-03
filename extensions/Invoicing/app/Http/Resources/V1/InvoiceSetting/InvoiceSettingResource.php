<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\InvoiceSetting;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Extensions\Invoicing\App\Service\InvoiceReferenceGenerator;
use Illuminate\Http\Request;

/**
 * @property InvoiceSetting $resource
 */
class InvoiceSettingResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var string|null Name of the seller (your company) */
            'seller_name' => $this->resource->seller_name,
            /** @var string|null VAT identification number of the seller */
            'seller_vatin' => $this->resource->seller_vatin,
            /** @var string|null */
            'seller_address_line_1' => $this->resource->seller_address_line_1,
            /** @var string|null */
            'seller_address_line_2' => $this->resource->seller_address_line_2,
            /** @var string|null */
            'seller_address_line_3' => $this->resource->seller_address_line_3,
            /** @var string|null */
            'seller_address_post_code' => $this->resource->seller_address_post_code,
            /** @var string|null */
            'seller_address_city' => $this->resource->seller_address_city,
            /** @var string|null ISO 3166-1 alpha-2 country code */
            'seller_address_country' => $this->resource->seller_address_country,
            /** @var string|null */
            'seller_phone' => $this->resource->seller_phone,
            /** @var string|null */
            'seller_email' => $this->resource->seller_email,
            /** @var string|null Default footer of new invoices */
            'footer_default' => $this->resource->footer_default,
            /** @var string|null Default notes of new invoices */
            'notes_default' => $this->resource->notes_default,
            /** @var int|null Default tax rate in hundredths of a percent (2000 = 20.00%) */
            'tax_rate_default' => $this->resource->tax_rate_default,
            /** @var bool */
            'e_invoicing_enabled' => $this->resource->e_invoicing_enabled,
            /** @var string|null URL of the logo */
            'logo_url' => app(InvoiceLogoStorage::class)->url($this->resource->logo_path),
            /** @var string */
            'organization_id' => $this->resource->organization_id,
            /** @var string|null Default IBAN of new invoices */
            'payment_iban_default' => $this->resource->payment_iban_default,
            /** @var string|null Default payment terms of new invoices */
            'payment_terms_default' => $this->resource->payment_terms_default,
            /** @var int|null Default number of days between invoice date and due date */
            'due_days_default' => $this->resource->due_days_default,
            /** @var string Format of new invoice references (placeholders: {YYYY}, {YY}, {SEQ:n}) */
            'reference_format' => $this->resource->reference_format,
            /** @var string Reference the next invoice created without reference would get (today) */
            'next_reference' => app(InvoiceReferenceGenerator::class)->peek($this->resource->organization),
        ];
    }
}
