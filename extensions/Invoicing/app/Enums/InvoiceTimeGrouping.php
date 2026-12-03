<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Enums;

/**
 * How billable time entries are grouped into invoice lines.
 * Within each group the time entries are additionally split by their billable rate.
 */
enum InvoiceTimeGrouping: string
{
    case Project = 'project';
    case ProjectTask = 'project_task';
    case Member = 'member';
    case TimeEntry = 'time_entry';

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_map(fn (InvoiceTimeGrouping $grouping): string => $grouping->value, self::cases());
    }
}
