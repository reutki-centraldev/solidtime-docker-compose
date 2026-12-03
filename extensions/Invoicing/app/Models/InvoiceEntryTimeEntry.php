<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Concerns\HasUuids;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Link between an invoice line and a time entry that is billed by it.
 * A time entry can only be linked once (unique), linked time entries are locked (see InvoicedTimeEntryObserver).
 *
 * @property string $id
 * @property string $invoice_entry_id
 * @property string $time_entry_id
 * @property string $invoice_id
 * @property int $seconds Snapshot of the duration of the time entry
 * @property int|null $billable_rate Snapshot of the billable rate of the time entry (cents per hour)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read InvoiceEntry $entry
 * @property-read Invoice $invoice
 * @property-read TimeEntry $timeEntry
 */
class InvoiceEntryTimeEntry extends Model
{
    use HasUuids;

    protected $table = 'invoice_entry_time_entries';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'seconds' => 'int',
        'billable_rate' => 'int',
    ];

    /**
     * @return BelongsTo<InvoiceEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(InvoiceEntry::class, 'invoice_entry_id');
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    /**
     * @return BelongsTo<TimeEntry, $this>
     */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class, 'time_entry_id');
    }
}
