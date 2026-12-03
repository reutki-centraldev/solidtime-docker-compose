<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Korridor\LaravelModelValidationRules\Rules\UniqueEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class InvoiceCopyRequest extends BaseFormRequest
{
    use InvoiceRequestRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule|UniqueEloquent>>
     */
    public function rules(): array
    {
        return [
            // Reference of the copy; if omitted the next reference is allocated
            'reference' => ['nullable', 'string', 'min:1', 'max:255', $this->referenceUniqueRule()],
        ];
    }

    public function getReference(): ?string
    {
        return $this->input('reference');
    }
}
