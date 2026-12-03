<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Organization;
use App\Rules\CurrencyRule;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * @property Organization $organization Organization from model binding
 * @property Invoice|null $invoice Invoice from model binding
 */
class InvoiceUpdateRequest extends BaseFormRequest
{
    use InvoiceRequestRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * All fields are optional, omitted fields are not changed. `entries` replaces all entries of the invoice:
     * entries with an `id` are updated, entries without an `id` are created, missing entries are deleted.
     * Invoices that are not drafts anymore only allow changes of `status`, `paid_date`, `due_at` and `notes`.
     *
     * @return array<string, array<string|ValidationRule|Enum|ConditionalRules>>
     */
    public function rules(): array
    {
        $rules = array_merge($this->invoiceContentRules(), [
            'status' => [Rule::enum(InvoiceStatus::class)],
            'seller_name' => ['string', 'min:1', 'max:255'],
            'invoice_recipient_id' => [
                'string',
                ExistsEloquent::make(InvoiceRecipient::class, null, function (Builder $builder): Builder {
                    /** @var Builder<InvoiceRecipient> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization')
                        ->where(function (Builder $builder): void {
                            /** @var Builder<InvoiceRecipient> $builder */
                            $builder->whereNull('archived_at');
                            if ($this->invoice !== null) {
                                // The current recipient can stay, even if it was archived in the meantime
                                $builder->orWhere('id', '=', $this->invoice->invoice_recipient_id);
                            }
                        });
                })->uuid(),
            ],
            'date' => ['string', 'date_format:Y-m-d'],
            'reference' => ['string', 'min:1', 'max:255', $this->referenceUniqueRule($this->invoice)],
            'currency' => ['string', new CurrencyRule],
            'entries.*.id' => [
                'nullable',
                'string',
                'distinct',
                ExistsEloquent::make(InvoiceEntry::class, null, function (Builder $builder): Builder {
                    /** @var Builder<InvoiceEntry> $builder */
                    return $builder->where('invoice_id', '=', $this->invoice?->getKey());
                })->uuid()->withMessage(__('invoicing::validation.invoice_entry_does_not_belong_to_invoice')),
            ],
        ], $this->entryRules(), $this->timeEntriesRules());

        foreach ($rules as $field => $fieldRules) {
            if (! str_contains($field, '.')) {
                array_unshift($fieldRules, 'sometimes');
                $rules[$field] = $fieldRules;
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $this->validatePercentageDiscount($validator, $this->invoice);
    }

    public function usesTimeEntries(): bool
    {
        if ($this->input('time_entries') !== null) {
            return true;
        }
        foreach ((array) $this->input('entries', []) as $entry) {
            if (is_array($entry) && ! empty($entry['time_entry_ids'])) {
                return true;
            }
        }

        return false;
    }
}
