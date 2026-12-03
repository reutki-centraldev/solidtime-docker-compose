<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\InvoiceRecipient;

use App\Http\Requests\V1\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class InvoiceRecipientIndexRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'page' => [
                'integer',
                'min:1',
                'max:2147483647',
            ],
            // Filter by archived status (default: all)
            'archived' => [
                'string',
                'in:true,false,all',
            ],
            // Filter by linked client
            'client_id' => [
                'string',
                'uuid',
            ],
        ];
    }

    public function getFilterArchived(): string
    {
        return $this->input('archived', 'all');
    }

    public function getFilterClientId(): ?string
    {
        return $this->input('client_id');
    }
}
