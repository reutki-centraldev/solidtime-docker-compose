<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Organization;
use App\Rules\CurrencyRule;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class InvoiceStoreRequest extends BaseFormRequest
{
    use InvoiceRequestRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * Money is in cents, `tax_rate` and percentage discounts are in hundredths of a percent (2000 = 20.00%).
     * Fields that are omitted are filled with the invoice template of the recipient and then with the defaults of
     * the invoice settings (`currency` falls back to the currency of the organization).
     * If `reference` is omitted the next reference is allocated (see `next_reference` of the invoice settings).
     *
     * @return array<string, array<string|ValidationRule|Enum|ConditionalRules>>
     */
    public function rules(): array
    {
        return array_merge($this->invoiceContentRules(), [
            'seller_name' => ['required', 'string', 'min:1', 'max:255'],
            'invoice_recipient_id' => [
                'required',
                'string',
                ExistsEloquent::make(InvoiceRecipient::class, null, function (Builder $builder): Builder {
                    /** @var Builder<InvoiceRecipient> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization')
                        ->whereNull('archived_at');
                })->uuid(),
            ],
            'date' => ['required', 'string', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'min:1', 'max:255', $this->referenceUniqueRule()],
            'currency' => ['sometimes', 'required', 'string', new CurrencyRule],
        ], $this->entryRules(), $this->timeEntriesRules());
    }

    public function withValidator(Validator $validator): void
    {
        $this->validatePercentageDiscount($validator);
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
