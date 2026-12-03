<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class InvoiceIndexRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'page' => [
                'integer',
                'min:1',
                'max:2147483647',
            ],
            // Filter by status
            'status' => [
                Rule::enum(InvoiceStatus::class),
            ],
            // Filter by invoice recipient
            'invoice_recipient_id' => [
                'string',
                'uuid',
            ],
            // Filter invoices with an invoice date on or after the given date (example: 2026-01-01)
            'date_from' => [
                'string',
                'date_format:Y-m-d',
            ],
            // Filter invoices with an invoice date on or before the given date (example: 2026-12-31)
            'date_to' => [
                'string',
                'date_format:Y-m-d',
            ],
        ];
    }

    public function getStatus(): ?InvoiceStatus
    {
        $status = $this->input('status');

        return $status !== null ? InvoiceStatus::from($status) : null;
    }
}
