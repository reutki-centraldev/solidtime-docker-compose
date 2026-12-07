<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Models;

use App\Models\Concerns\CustomAuditable;
use App\Models\Concerns\HasUuids;
use App\Models\Organization;
use Extensions\Invoicing\Database\Factories\InvoiceSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property string $id
 * @property string $organization_id
 * @property string|null $seller_name
 * @property string|null $seller_vatin
 * @property string|null $seller_address_line_1
 * @property string|null $seller_address_line_2
 * @property string|null $seller_address_line_3
 * @property string|null $seller_address_post_code
 * @property string|null $seller_address_city
 * @property string|null $seller_address_country
 * @property string|null $seller_phone
 * @property string|null $seller_email
 * @property string|null $footer_default
 * @property string|null $notes_default
 * @property int|null $tax_rate_default Tax rate in hundredths of a percent (2000 = 20.00%)
 * @property bool $e_invoicing_enabled
 * @property string|null $logo_path
 * @property string|null $payment_iban_default
 * @property string|null $payment_terms_default
 * @property int|null $due_days_default
 * @property string $reference_format
 * @property string|null $layout_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 *
 * @method static InvoiceSettingFactory factory()
 */
class InvoiceSetting extends Model implements AuditableContract
{
    use CustomAuditable;

    /** @use HasFactory<InvoiceSettingFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'invoice_settings';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tax_rate_default' => 'int',
        'e_invoicing_enabled' => 'bool',
        'due_days_default' => 'int',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'e_invoicing_enabled' => false,
        'reference_format' => '{YYYY}-{SEQ:4}',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    protected static function newFactory(): InvoiceSettingFactory
    {
        return InvoiceSettingFactory::new();
    }
}
