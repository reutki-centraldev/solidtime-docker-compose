<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Concerns\HasUuids;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Last allocated invoice number per organization and year (the sequence is reset every year).
 *
 * @property string $id
 * @property string $organization_id
 * @property int $year
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 */
class InvoiceReferenceCounter extends Model
{
    use HasUuids;

    protected $table = 'invoice_reference_counters';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'year' => 'int',
        'last_number' => 'int',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
