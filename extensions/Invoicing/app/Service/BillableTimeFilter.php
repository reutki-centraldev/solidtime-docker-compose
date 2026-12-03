<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use Carbon\CarbonImmutable;
use Extensions\Invoicing\App\Enums\InvoiceTimeGrouping;

/**
 * Selection of billable time entries for an invoice.
 * The period is given as dates (inclusive) in the timezone of the user.
 */
readonly class BillableTimeFilter
{
    /**
     * @param  array<string>|null  $projectIds
     */
    public function __construct(
        public string $start,
        public string $end,
        public string $timezone,
        public ?string $clientId = null,
        public ?array $projectIds = null,
        public InvoiceTimeGrouping $grouping = InvoiceTimeGrouping::Project,
    ) {}

    /**
     * @param  array{start: string, end: string, client_id?: string|null, project_ids?: array<string>|null, group?: string|null}  $data
     */
    public static function fromArray(array $data, string $timezone): self
    {
        $group = $data['group'] ?? null;

        return new self(
            start: $data['start'],
            end: $data['end'],
            timezone: $timezone,
            clientId: $data['client_id'] ?? null,
            projectIds: $data['project_ids'] ?? null,
            grouping: $group !== null ? InvoiceTimeGrouping::from($group) : InvoiceTimeGrouping::Project,
        );
    }

    /**
     * Start of the period in UTC (inclusive).
     */
    public function startUtc(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->start, $this->timezone)
            ->startOfDay()
            ->utc();
    }

    /**
     * End of the period in UTC (exclusive, start of the day after the end date).
     */
    public function endUtc(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->end, $this->timezone)
            ->addDay()
            ->startOfDay()
            ->utc();
    }
}
