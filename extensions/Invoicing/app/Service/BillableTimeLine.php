<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

/**
 * Suggested invoice line built from billable time entries.
 */
class BillableTimeLine
{
    /**
     * @param  array<string>  $timeEntryIds
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public int $unitPrice,
        public string $quantity,
        public ?string $projectId,
        public ?string $taskId,
        public array $timeEntryIds,
        public int $seconds,
    ) {}

    /**
     * @return array{name: string, description: string|null, unit_price: int, quantity: float, project_id: string|null, task_id: string|null, time_entry_ids: array<string>, seconds: int}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'unit_price' => $this->unitPrice,
            'quantity' => (float) $this->quantity,
            'project_id' => $this->projectId,
            'task_id' => $this->taskId,
            'time_entry_ids' => $this->timeEntryIds,
            'seconds' => $this->seconds,
        ];
    }
}
