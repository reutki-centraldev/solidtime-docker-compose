<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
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
            /** @var string ID */
            'id' => $this->resource->id,
            /** @var string */
            'organization_id' => $this->resource->organization_id,
            /** @var string Name */
            'name' => $this->resource->name,
            /** @var string|null VAT identification number */
            'vatin' => $this->resource->vatin,
            /** @var string|null */
            'address_line_1' => $this->resource->address_line_1,
            /** @var string|null */
            'address_line_2' => $this->resource->address_line_2,
            /** @var string|null */
            'address_line_3' => $this->resource->address_line_3,
            /** @var string|null */
            'address_post_code' => $this->resource->address_post_code,
            /** @var string|null */
            'address_city' => $this->resource->address_city,
            /** @var string|null ISO 3166-1 alpha-2 country code */
            'address_country' => $this->resource->address_country,
            /** @var string|null */
            'phone' => $this->resource->phone,
            /** @var string|null */
            'email' => $this->resource->email,
            /** @var bool Whether the recipient is archived */
            'is_archived' => $this->resource->is_archived,
            /** @var string|null When the recipient was archived */
            'archived_at' => $this->formatDateTime($this->resource->archived_at),
            /** @var int Number of invoices of the recipient */
            'invoices_count' => (int) ($this->resource->invoices_count ?? 0),
            /** @var bool Whether the recipient is used by an invoice that is not a draft (the recipient is locked then) */
            'has_non_draft_invoices' => (bool) ($this->resource->has_non_draft_invoices ?? false),
            /** @var string|null Client the recipient belongs to */
            'client_id' => $this->resource->client_id,
            /** @var string|null When the recipient was created */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null When the recipient was last updated */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
