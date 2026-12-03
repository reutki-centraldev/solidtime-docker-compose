<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Concerns\CustomAuditable;
use App\Models\Concerns\HasUuids;
use App\Models\Organization;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $invoice_recipient_id
 * @property string $reference
 * @property InvoiceStatus $status
 * @property Carbon $date
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_date
 * @property Carbon|null $billing_period_start
 * @property Carbon|null $billing_period_end
 * @property string $seller_name
 * @property string|null $seller_vatin
 * @property string|null $seller_address_line_1
 * @property string|null $seller_address_line_2
 * @property string|null $seller_address_line_3
 * @property string|null $seller_address_post_code
 * @property string|null $seller_address_city
 * @property string|null $seller_address_country
 * @property string|null $seller_phone
 * @property string|null $seller_email
 * @property string|null $seller_logo_path
 * @property string $currency
 * @property string|null $payment_iban
 * @property int $tax_rate Tax rate in hundredths of a percent (2000 = 20.00%)
 * @property InvoiceDiscountType $discount_type
 * @property int $discount_amount Cents (fixed) or hundredths of a percent (percentage)
 * @property string|null $footer
 * @property string|null $notes
 * @property string|null $payment_terms
 * @property bool $is_eu_reverse_charge
 * @property int $subtotal
 * @property int $discount_total
 * @property int $tax_total
 * @property int $total
 * @property Carbon|null $sent_at
 * @property string|null $pdf_path
 * @property InvoiceLayout $layout
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read InvoiceRecipient $recipient
 * @property-read Collection<int, InvoiceEntry> $entries
 * @property-read Collection<int, InvoiceEntryTimeEntry> $timeEntryLinks
 *
 * @method static InvoiceFactory factory()
 */
class Invoice extends Model implements AuditableContract
{
    use CustomAuditable;

    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'invoices';

    /**
     * Fields that can still be changed after an invoice left the draft status.
     */
    public const array FIELDS_EDITABLE_AFTER_DRAFT = [
        'status',
        'paid_date',
        'due_at',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'status' => InvoiceStatus::class,
        'date' => 'date',
        'due_at' => 'date',
        'paid_date' => 'date',
        'billing_period_start' => 'date',
        'billing_period_end' => 'date',
        'tax_rate' => 'int',
        'discount_type' => InvoiceDiscountType::class,
        'discount_amount' => 'int',
        'is_eu_reverse_charge' => 'bool',
        'subtotal' => 'int',
        'discount_total' => 'int',
        'tax_total' => 'int',
        'total' => 'int',
        'sent_at' => 'datetime',
        'layout' => InvoiceLayout::class,
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'tax_rate' => 0,
        'discount_type' => 'fixed',
        'discount_amount' => 0,
        'is_eu_reverse_charge' => false,
        'subtotal' => 0,
        'discount_total' => 0,
        'tax_total' => 0,
        'total' => 0,
        'layout' => 'classic',
    ];

    /**
     * Attributes to exclude from the Audit.
     *
     * @var array<string>
     */
    protected array $auditExclude = [
        'pdf_path',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<InvoiceRecipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(InvoiceRecipient::class, 'invoice_recipient_id');
    }

    /**
     * @return HasMany<InvoiceEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(InvoiceEntry::class, 'invoice_id');
    }

    /**
     * @return HasMany<InvoiceEntryTimeEntry, $this>
     */
    public function timeEntryLinks(): HasMany
    {
        return $this->hasMany(InvoiceEntryTimeEntry::class, 'invoice_id');
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
    }

    protected static function newFactory(): InvoiceFactory
    {
        return InvoiceFactory::new();
    }
}
