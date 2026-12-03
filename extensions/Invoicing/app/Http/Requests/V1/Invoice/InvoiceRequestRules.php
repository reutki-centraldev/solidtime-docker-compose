<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Models\Client;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Rules\Base64ImageRule;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Enums\InvoiceTimeGrouping;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Rules\CountryCodeRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;
use Korridor\LaravelModelValidationRules\Rules\UniqueEloquent;

/**
 * Validation rules shared by the invoice store and update requests.
 *
 * @property Organization|null $organization Organization from model binding
 */
trait InvoiceRequestRules
{
    /**
     * Rules for the seller snapshot, money and text fields.
     *
     * @return array<string, array<string|ValidationRule|Enum|ConditionalRules>>
     */
    protected function invoiceContentRules(): array
    {
        return [
            'due_at' => ['nullable', 'string', 'date_format:Y-m-d'],
            'paid_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'seller_logo' => ['nullable', 'string', new Base64ImageRule],
            'seller_vatin' => ['nullable', 'string', 'max:255'],
            'seller_address_line_1' => ['nullable', 'string', 'max:255'],
            'seller_address_line_2' => ['nullable', 'string', 'max:255'],
            'seller_address_line_3' => ['nullable', 'string', 'max:255'],
            'seller_address_post_code' => ['nullable', 'string', 'max:255'],
            'seller_address_city' => ['nullable', 'string', 'max:255'],
            'seller_address_country' => ['nullable', 'string', new CountryCodeRule],
            'seller_phone' => ['nullable', 'string', 'max:255'],
            'seller_email' => ['nullable', 'string', 'email', 'max:255'],
            'billing_period_start' => ['nullable', 'string', 'date_format:Y-m-d'],
            'billing_period_end' => array_merge(['nullable', 'string', 'date_format:Y-m-d'], $this->input('billing_period_start') !== null ? ['after_or_equal:billing_period_start'] : []),
            'payment_iban' => ['nullable', 'string', 'max:255'],
            'tax_rate' => ['integer', 'min:0', 'max:2147483647'],
            'discount_amount' => $this->moneyRules(true),
            'discount_type' => [Rule::enum(InvoiceDiscountType::class)],
            'footer' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'payment_terms' => ['nullable', 'string', 'max:5000'],
            'is_eu_reverse_charge' => ['boolean'],
            // PDF layout (omitted on create: template of the recipient, then invoice settings, then classic)
            'layout' => [Rule::enum(InvoiceLayout::class)],
        ];
    }

    /**
     * @return array<string, array<string|ValidationRule>>
     */
    protected function entryRules(): array
    {
        return [
            'entries' => ['array', 'max:500'],
            'entries.*' => ['array'],
            'entries.*.name' => ['required', 'string', 'min:1', 'max:255'],
            'entries.*.description' => ['nullable', 'string', 'max:5000'],
            'entries.*.unit_price' => array_merge(['required'], $this->moneyRules(true)),
            'entries.*.quantity' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'entries.*.project_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Project::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Project> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            'entries.*.task_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Task::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Task> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Time entries billed by this line; they are locked as long as they are linked
            'entries.*.time_entry_ids' => ['nullable', 'array', 'max:10000'],
            'entries.*.time_entry_ids.*' => ['string', 'uuid'],
        ];
    }

    /**
     * Lines built by the server from billable time entries (alternative to entries[].time_entry_ids).
     *
     * @return array<string, array<string|ValidationRule|Enum>>
     */
    protected function timeEntriesRules(): array
    {
        return [
            'time_entries' => ['nullable', 'array'],
            // First day of the period (inclusive) in the timezone of the user
            'time_entries.start' => ['required_with:time_entries', 'string', 'date_format:Y-m-d'],
            // Last day of the period (inclusive) in the timezone of the user
            'time_entries.end' => ['required_with:time_entries', 'string', 'date_format:Y-m-d', 'after_or_equal:time_entries.start'],
            'time_entries.client_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Client::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Client> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            'time_entries.project_ids' => ['nullable', 'array'],
            'time_entries.project_ids.*' => [
                'string',
                ExistsEloquent::make(Project::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Project> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            'time_entries.group' => ['nullable', Rule::enum(InvoiceTimeGrouping::class)],
        ];
    }

    protected function referenceUniqueRule(?Invoice $ignore = null): UniqueEloquent
    {
        return UniqueEloquent::make(Invoice::class, 'reference', function (Builder $builder): Builder {
            /** @var Builder<Invoice> $builder */
            return $builder->whereBelongsTo($this->organization, 'organization');
        })->ignore($ignore?->getKey())->withCustomTranslation('invoicing::validation.reference_already_exists');
    }

    protected function validatePercentageDiscount(Validator $validator, ?Invoice $invoice = null): void
    {
        $validator->after(function (Validator $validator) use ($invoice): void {
            $type = $this->input('discount_type', $invoice?->discount_type->value);
            $amount = $this->input('discount_amount', $invoice?->discount_amount);
            if ($type === InvoiceDiscountType::Percentage->value && is_numeric($amount) && (int) $amount > 10000) {
                $validator->errors()->add('discount_amount', __('invoicing::validation.percentage_discount_max'));
            }
        });
    }
}
