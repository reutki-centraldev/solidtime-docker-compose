<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\Invoice;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * @property Invoice $resource
 */
class InvoiceResource extends BaseResource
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
            'invoice_recipient_id' => $this->resource->invoice_recipient_id,
            /** Invoice number */
            'reference' => $this->resource->reference,
            'seller_name' => $this->resource->seller_name,
            /** Name of the recipient */
            'recipient' => $this->resource->recipient->name,
            /** Status (draft, sent, paid, cancelled) */
            'status' => $this->resource->status->value,
            /** Translated status */
            'status_label' => $this->resource->status->label(),
            /** @var string Invoice date (Y-m-d) */
            'date' => $this->formatDate($this->resource->date),
            /** Due date (Y-m-d) */
            'due_at' => $this->formatDate($this->resource->due_at),
            /** Date the invoice was paid (Y-m-d) */
            'paid_date' => $this->formatDate($this->resource->paid_date),
            /** ISO 4217 currency code */
            'currency' => $this->resource->currency,
            /** Sum of all lines in cents */
            'subtotal' => $this->resource->subtotal,
            /** Total incl. tax in cents */
            'total' => $this->resource->total,
            /** @var string|null */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
