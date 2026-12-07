<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Client;
use App\Models\Concerns\CustomAuditable;
use App\Models\Concerns\HasUuids;
use App\Models\Organization;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\Database\Factories\InvoiceRecipientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
 * @property string|null $client_id
 * @property string $name
 * @property string|null $vatin
 * @property string|null $address_line_1
 * @property string|null $address_line_2
 * @property string|null $address_line_3
 * @property string|null $address_post_code
 * @property string|null $address_city
 * @property string|null $address_country
 * @property string|null $phone
 * @property string|null $email
 * @property Carbon|null $archived_at
 * @property string|null $currency_default
 * @property int|null $due_days_default
 * @property int|null $tax_rate_default Tax rate in hundredths of a percent (2000 = 20.00%)
 * @property string|null $payment_iban_default
 * @property string|null $payment_terms_default
 * @property string|null $notes_default
 * @property string|null $footer_default
 * @property string|null $logo_path
 * @property string|null $layout_default
 * @property string|null $reference_format
 * @property-read bool $is_archived
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read Client|null $client
 * @property-read Collection<int, Invoice> $invoices
 * @property-read int|null $invoices_count
 * @property-read bool|null $has_non_draft_invoices
 *
 * @method static InvoiceRecipientFactory factory()
 */
class InvoiceRecipient extends Model implements AuditableContract
{
    use CustomAuditable;

    /** @use HasFactory<InvoiceRecipientFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'invoice_recipients';

    /**
     * Fields that describe the recipient on the invoice. They are locked once the recipient is used by a non-draft invoice.
     */
    public const array CONTENT_FIELDS = [
        'name',
        'vatin',
        'address_line_1',
        'address_line_2',
        'address_line_3',
        'address_post_code',
        'address_city',
        'address_country',
        'phone',
        'email',
    ];

    /**
     * Invoice template of the recipient: defaults for new invoices of this recipient (they win over the invoice
     * settings). They are not shown on invoices, so they stay editable on locked recipients. The logo is handled
     * separately (`logo` / `logo_path`).
     */
    public const array TEMPLATE_FIELDS = [
        'currency_default',
        'due_days_default',
        'tax_rate_default',
        'payment_iban_default',
        'payment_terms_default',
        'notes_default',
        'footer_default',
        'layout_default',
        'reference_format',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'archived_at' => 'datetime',
        'due_days_default' => 'int',
        'tax_rate_default' => 'int',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'invoice_recipient_id');
    }

    /**
     * Load the aggregates that are part of the API resource.
     */
    public function loadResourceAggregates(): self
    {
        $this->loadCount('invoices');
        $this->setAttribute('has_non_draft_invoices', $this->hasNonDraftInvoices());

        return $this;
    }

    /**
     * @param  Builder<InvoiceRecipient>  $builder
     * @return Builder<InvoiceRecipient>
     */
    public function scopeWithResourceAggregates(Builder $builder): Builder
    {
        return $builder->withCount('invoices')
            ->withExists([
                'invoices as has_non_draft_invoices' => function (Builder $builder): void {
                    /** @var Builder<Invoice> $builder */
                    $builder->where('status', '!=', InvoiceStatus::Draft->value);
                },
            ]);
    }

    public function hasNonDraftInvoices(): bool
    {
        return $this->invoices()->where('status', '!=', InvoiceStatus::Draft->value)->exists();
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function isArchived(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => isset($attributes['archived_at']),
        );
    }

    protected static function newFactory(): InvoiceRecipientFactory
    {
        return InvoiceRecipientFactory::new();
    }
}
