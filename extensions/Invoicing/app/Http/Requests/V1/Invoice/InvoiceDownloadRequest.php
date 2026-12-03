<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class InvoiceDownloadRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            // Embed an e-invoice (not available yet)
            'with_e_invoice' => [
                'required',
                'boolean',
            ],
        ];
    }

    public function getWithEInvoice(): bool
    {
        return (bool) $this->input('with_e_invoice');
    }
}
