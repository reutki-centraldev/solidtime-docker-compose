<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Illuminate\Http\Request;

/**
 * @property InvoiceRecipient $resource
 */
class InvoiceRecipientResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null>
     */
    public function toArray(Request $request): array
    {
        return [
            /** ID */
            'id' => $this->resource->id,
            'organization_id' => $this->resource->organization_id,
            /** Name */
            'name' => $this->resource->name,
            /** VAT identification number */
            'vatin' => $this->resource->vatin,
            'address_line_1' => $this->resource->address_line_1,
            'address_line_2' => $this->resource->address_line_2,
            'address_line_3' => $this->resource->address_line_3,
            'address_post_code' => $this->resource->address_post_code,
            'address_city' => $this->resource->address_city,
            /** ISO 3166-1 alpha-2 country code */
            'address_country' => $this->resource->address_country,
            'phone' => $this->resource->phone,
            'email' => $this->resource->email,
            /** Whether the recipient is archived */
            'is_archived' => $this->resource->is_archived,
            /** @var string|null When the recipient was archived */
            'archived_at' => $this->formatDateTime($this->resource->archived_at),
            /** Number of invoices of the recipient */
            'invoices_count' => (int) ($this->resource->invoices_count ?? 0),
            /** Whether the recipient is used by an invoice that is not a draft (the recipient is locked then) */
            'has_non_draft_invoices' => (bool) ($this->resource->has_non_draft_invoices ?? false),
            /** Client the recipient belongs to */
            'client_id' => $this->resource->client_id,
            'currency_default' => $this->resource->currency_default,
            'due_days_default' => $this->resource->due_days_default,
            'tax_rate_default' => $this->resource->tax_rate_default,
            'payment_iban_default' => $this->resource->payment_iban_default,
            'payment_terms_default' => $this->resource->payment_terms_default,
            'notes_default' => $this->resource->notes_default,
            'footer_default' => $this->resource->footer_default,
            'logo_url' => app(InvoiceLogoStorage::class)->url($this->resource->logo_path),
            'layout_default' => $this->resource->layout_default,
            'reference_format' => $this->resource->reference_format,
            /** @var string|null When the recipient was created */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null When the recipient was last updated */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
