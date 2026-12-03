<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\Invoice;

use App\Http\Resources\V1\BaseResource;
use Extensions\Invoicing\App\Service\BillableTimeLine;
use Extensions\Invoicing\App\Service\BillableTimeResult;
use Illuminate\Http\Request;

/**
 * @property BillableTimeResult $resource
 */
class InvoiceBillableTimeResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var array<array{name: string, description: string|null, unit_price: int, quantity: float, project_id: string|null, task_id: string|null, time_entry_ids: array<string>, seconds: int}> Suggested invoice entries */
            'entries' => array_map(fn (BillableTimeLine $line): array => $line->toArray(), $this->resource->lines),
            /** @var int */
            'total_seconds' => $this->resource->totalSeconds,
            /** @var array<array{key: string, message: string, time_entry_ids: array<string>}> */
            'warnings' => $this->resource->warnings,
        ];
    }
}
