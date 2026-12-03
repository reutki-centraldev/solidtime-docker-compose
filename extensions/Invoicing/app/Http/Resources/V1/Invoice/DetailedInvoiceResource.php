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
            /** ID */
            'id' => $this->resource->id,
            'organization_id' => $this->resource->organization_id,
            'invoice_recipient_id' => $this->resource->invoice_recipient_id,
            /** Invoice number */
            'reference' => $this->resource->reference,
            'seller_name' => $this->resource->seller_name,
            'seller_vatin' => $this->resource->seller_vatin,
            'seller_address_line_1' => $this->resource->seller_address_line_1,
            'seller_address_line_2' => $this->resource->seller_address_line_2,
            'seller_address_line_3' => $this->resource->seller_address_line_3,
            'seller_address_post_code' => $this->resource->seller_address_post_code,
            'seller_address_city' => $this->resource->seller_address_city,
            /** ISO 3166-1 alpha-2 country code */
            'seller_address_country' => $this->resource->seller_address_country,
            'seller_phone' => $this->resource->seller_phone,
            'seller_email' => $this->resource->seller_email,
            /** @var string|null URL of the logo snapshot of the invoice */
            'seller_logo_url' => app(InvoiceLogoStorage::class)->url($this->resource->seller_logo_path),
            'recipient' => new InvoiceRecipientResource($this->resource->recipient),
            /** Date the invoice was paid (Y-m-d) */
            'paid_date' => $this->formatDate($this->resource->paid_date),
            /** Due date (Y-m-d) */
            'due_at' => $this->formatDate($this->resource->due_at),
            /** percentage or fixed */
            'discount_type' => $this->resource->discount_type->value,
            /** Cents (fixed) or hundredths of a percent (percentage) */
            'discount_amount' => $this->resource->discount_amount,
            /** Tax rate in hundredths of a percent (2000 = 20.00%) */
            'tax_rate' => $this->resource->tax_rate,
            'payment_iban' => $this->resource->payment_iban,
            /** Status (draft, sent, paid, cancelled) */
            'status' => $this->resource->status->value,
            /** Translated status */
            'status_label' => $this->resource->status->label(),
            /** ISO 4217 currency code */
            'currency' => $this->resource->currency,
            /** @var string Invoice date (Y-m-d) */
            'date' => $this->formatDate($this->resource->date),
            'footer' => $this->resource->footer,
            'notes' => $this->resource->notes,
            'payment_terms' => $this->resource->payment_terms,
            /** Whether the EU reverse charge applies (no tax is charged) */
            'is_eu_reverse_charge' => $this->resource->is_eu_reverse_charge,
            /** PDF layout */
            'layout' => $this->resource->layout->value,
            /** (Y-m-d) */
            'billing_period_start' => $this->formatDate($this->resource->billing_period_start),
            /** (Y-m-d) */
            'billing_period_end' => $this->formatDate($this->resource->billing_period_end),
            /** Sum of all lines in cents */
            'subtotal' => $this->resource->subtotal,
            /** Discount in cents */
            'discount_total' => $this->resource->discount_total,
            /** Tax in cents */
            'tax_total' => $this->resource->tax_total,
            /** Total incl. tax in cents */
            'total' => $this->resource->total,
            /** @var string|null When the invoice was marked as sent */
            'sent_at' => $this->formatDateTime($this->resource->sent_at),
            /** @var string|null */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
            /** Entries ordered by order_index */
            'entries' => InvoiceEntryResource::collection($this->resource->entries),
        ];
    }
}
