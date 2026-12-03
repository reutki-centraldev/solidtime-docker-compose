<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\Invoice;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Service\InvoiceCalculator;
use Illuminate\Http\Request;

/**
 * @property InvoiceEntry $resource
 */
class InvoiceEntryResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|float|array<string>|null>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var string ID */
            'id' => $this->resource->id,
            /** @var string */
            'invoice_id' => $this->resource->invoice_id,
            /** @var string */
            'name' => $this->resource->name,
            /** @var string|null */
            'description' => $this->resource->description,
            /** @var int Price per unit in cents */
            'unit_price' => $this->resource->unit_price,
            /** @var float Quantity (for time: hours) */
            'quantity' => (float) $this->resource->quantity,
            /** @var int Position of the entry */
            'order_index' => $this->resource->order_index,
            /** @var int round(unit_price * quantity) in cents */
            'line_total' => app(InvoiceCalculator::class)->lineTotal($this->resource->unit_price, $this->resource->quantity),
            /** @var string|null */
            'project_id' => $this->resource->project_id,
            /** @var string|null */
            'task_id' => $this->resource->task_id,
            /** @var array<string> Time entries billed by this entry */
            'time_entry_ids' => $this->resource->relationLoaded('timeEntryLinks')
                ? $this->resource->timeEntryLinks->map(fn (InvoiceEntryTimeEntry $link): string => $link->time_entry_id)->values()->all()
                : $this->resource->timeEntryLinks()->pluck('time_entry_id')->all(),
            /** @var string|null */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** @var string|null */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
