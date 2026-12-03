<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Requests\V1\Invoice;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Project;
use Extensions\Invoicing\App\Enums\InvoiceTimeGrouping;
use Extensions\Invoicing\App\Service\BillableTimeFilter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class InvoiceBillableTimeRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            // First day of the period (inclusive) in the timezone of the user (example: 2026-11-01)
            'start' => ['required', 'string', 'date_format:Y-m-d'],
            // Last day of the period (inclusive) in the timezone of the user (example: 2026-11-30)
            'end' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:start'],
            // Only time entries of this client
            'client_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Client::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Client> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Only time entries of these projects
            'project_ids' => ['nullable', 'array'],
            'project_ids.*' => [
                'string',
                ExistsEloquent::make(Project::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Project> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Grouping of the lines (default: project)
            'group' => ['nullable', Rule::enum(InvoiceTimeGrouping::class)],
        ];
    }

    public function getFilter(string $timezone): BillableTimeFilter
    {
        $group = $this->input('group');

        return new BillableTimeFilter(
            start: $this->input('start'),
            end: $this->input('end'),
            timezone: $timezone,
            clientId: $this->input('client_id'),
            projectIds: $this->input('project_ids'),
            grouping: $group !== null ? InvoiceTimeGrouping::from($group) : InvoiceTimeGrouping::Project,
        );
    }
}
