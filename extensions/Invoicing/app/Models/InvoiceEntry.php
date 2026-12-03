<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Concerns\AuditableThroughParent;
use App\Models\Concerns\CustomAuditable;
use App\Models\Concerns\HasUuids;
use App\Models\Project;
use App\Models\Task;
use Extensions\Invoicing\Database\Factories\InvoiceEntryFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property string $id
 * @property string $invoice_id
 * @property string $name
 * @property string|null $description
 * @property int $unit_price Price per unit in cents
 * @property string $quantity Decimal with 4 decimal places
 * @property int $order_index
 * @property string|null $project_id
 * @property string|null $task_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice $invoice
 * @property-read Project|null $project
 * @property-read Task|null $task
 * @property-read Collection<int, InvoiceEntryTimeEntry> $timeEntryLinks
 *
 * @method static InvoiceEntryFactory factory()
 */
class InvoiceEntry extends Model implements AuditableContract, AuditableThroughParent
{
    use CustomAuditable;

    /** @use HasFactory<InvoiceEntryFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'invoice_entries';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'unit_price' => 'int',
        'quantity' => 'decimal:4',
        'order_index' => 'int',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    /**
     * @return HasMany<InvoiceEntryTimeEntry, $this>
     */
    public function timeEntryLinks(): HasMany
    {
        return $this->hasMany(InvoiceEntryTimeEntry::class, 'invoice_entry_id');
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function getAuditParentRelation(): BelongsTo
    {
        return $this->invoice();
    }

    protected static function newFactory(): InvoiceEntryFactory
    {
        return InvoiceEntryFactory::new();
    }
}
