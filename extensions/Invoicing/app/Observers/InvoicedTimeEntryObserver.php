<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Observers;

use App\Models\TimeEntry;
use Extensions\Invoicing\App\Exceptions\Api\TimeEntryIsInvoiced;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;

/**
 * Time entries that are linked to an invoice are locked: the fields that influence the invoice can not be changed
 * and the time entry can not be deleted. The description and the tags can still be changed.
 *
 * Note: Only Eloquent model events are observed, bulk queries are additionally protected by the foreign key
 * (restrict on delete) of invoice_entry_time_entries.time_entry_id.
 */
class InvoicedTimeEntryObserver
{
    public const array LOCKED_FIELDS = [
        'start',
        'end',
        'billable',
        'project_id',
        'task_id',
        'member_id',
        'user_id',
        'type',
    ];

    /**
     * @throws TimeEntryIsInvoiced
     */
    public function updating(TimeEntry $timeEntry): void
    {
        if ($timeEntry->isDirty(self::LOCKED_FIELDS) && $this->isInvoiced($timeEntry)) {
            throw new TimeEntryIsInvoiced;
        }
    }

    /**
     * @throws TimeEntryIsInvoiced
     */
    public function deleting(TimeEntry $timeEntry): void
    {
        if ($this->isInvoiced($timeEntry)) {
            throw new TimeEntryIsInvoiced;
        }
    }

    private function isInvoiced(TimeEntry $timeEntry): bool
    {
        return InvoiceEntryTimeEntry::query()
            ->where('time_entry_id', '=', $timeEntry->getKey())
            ->exists();
    }
}
