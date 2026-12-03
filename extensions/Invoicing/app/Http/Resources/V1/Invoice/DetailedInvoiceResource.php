<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\Invoice;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient\InvoiceRecipientResource;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Illuminate\Http\Request;

/**
 * @property Invoice $resource
 */
class DetailedInvoiceResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var string ID */
            'id' => $this->resource->id,
            /** @var string */
            'organization_id' => $this->resource->organization_id,
            /** @var string */
            'invoice_recipient_id' => $this->resource->invoice_recipient_id,
            /** @var string Invoice number */
            'reference' => $this->resource->reference,
            /** @var string */
            'seller_name' => $this->resource->seller_name,
            /** @var string|null */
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
            /** @var string|null URL of the logo snapshot of the invoice */
            'seller_logo_url' => app(InvoiceLogoStorage::class)->url($this->resource->seller_logo_path),
            /** @var InvoiceRecipientResource */
            'recipient' => new InvoiceRecipientResource($this->resource->recipient),
            /** @var string|null Date the invoice was paid (Y-m-d) */
            'paid_date' => $this->formatDate($this->resource->paid_date),
            /** @var string|null Due date (Y-m-d) */
            'due_at' => $this->formatDate($this->resource->due_at),
            /** @var string percentage or fixed */
            'discount_type' => $this->resource->discount_type->value,
            /** @var int Cents (fixed) or hundredths of a percent (percentage) */
            'discount_amount' => $this->resource->discount_amount,
            /** @var int Tax rate in hundredths of a percent (2000 = 20.00%) */
            'tax_rate' => $this->resource->tax_rate,
            /** @var string|null */
            'payment_iban' => $this->resource->payment_iban,
            /** @var string Status (draft, sent, paid, cancelled) */
            'status' => $this->resource->status->value,
            /** @var string Translated status */
            'status_label' => $this->resource->status->label(),
            /** @var string ISO 4217 currency code */
            'currency' => $this->resource->currency,
            /** @var string Invoice date (Y-m-d) */
            'date' => $this->formatDate($this->resource->date),
            /** @var string|null */
            'footer' => $this->resource->footer,
            /** @var string|null */
            'notes' => $this->resource->notes,
            /** @var string|null */
            'payment_terms' => $this->resource->payment_terms,
            /** @var bool Whether the EU reverse charge applies (no tax is charged) */
            'is_eu_reverse_charge' => $this->resource->is_eu_reverse_charge,
            /** @var string|null (Y-m-d) */
            'billing_period_start' => $this->formatDate($this->resource->billing_period_start),
            /** @var string|null (Y-m-d) */
            'billing_period_end' => $this->formatDate($this->resource->billing_period_end),
            /** @var int Sum of all lines in cents */
            'subtotal' => $this->resource->subtotal,
            /** @var int Discount in cents */
            'discount_total' => $this->resource->discount_total,
            /** @var int Tax in cents */
            'tax_total' => $this->resource->tax_total,
            /** @var int Total incl. tax in cents */
            'total' => $this->resource->total,
            /** @var string|null When the invoice was marked as sent */
            'sent_at' => $this->formatDateTime($this->resource->sent_at),
            /** @var string|null */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
            /** @var array<InvoiceEntryResource> Entries ordered by order_index */
            'entries' => InvoiceEntryResource::collection($this->resource->entries),
        ];
    }
}
