<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use App\Models\Organization;
use App\Models\TimeEntry;
use App\Service\LocalizationService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Extensions\Invoicing\App\Enums\InvoiceTimeGrouping;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns billable time entries into suggested invoice lines.
 *
 * Only stopped, billable work time entries that are not linked to an invoice yet are used.
 * The lines are grouped by the given grouping and split by distinct billable rate,
 * the quantity is in hours (4 decimals) and the unit price is the billable rate (cents per hour).
 */
class InvoiceTimeEntryBuilder
{
    public const string WARNING_WITHOUT_BILLABLE_RATE = 'time_entries_without_billable_rate';

    /**
     * Time entries that can be invoiced: work time, billable, stopped, in the organization.
     *
     * @return Builder<TimeEntry>
     */
    public function invoiceableQuery(Organization $organization): Builder
    {
        return TimeEntry::query()
            ->whereBelongsTo($organization, 'organization')
            ->workTime()
            ->where('billable', '=', true)
            ->whereNotNull('end');
    }

    /**
     * @return Builder<TimeEntry>
     */
    public function query(Organization $organization, BillableTimeFilter $filter): Builder
    {
        $query = $this->invoiceableQuery($organization)
            ->where('start', '>=', $filter->startUtc())
            ->where('start', '<', $filter->endUtc())
            ->whereNotExists(function (\Illuminate\Database\Query\Builder $builder): void {
                $builder->selectRaw('1')
                    ->from((new InvoiceEntryTimeEntry)->getTable())
                    ->whereColumn('invoice_entry_time_entries.time_entry_id', 'time_entries.id');
            })
            ->orderBy('start')
            ->orderBy('id');

        if ($filter->clientId !== null) {
            $query->where('client_id', '=', $filter->clientId);
        }
        if ($filter->projectIds !== null && count($filter->projectIds) > 0) {
            $query->whereIn('project_id', $filter->projectIds);
        }

        return $query;
    }

    /**
     * @param  bool  $lockForUpdate  Lock the selected time entries (use when the lines are persisted)
     */
    public function build(Organization $organization, BillableTimeFilter $filter, bool $lockForUpdate = false): BillableTimeResult
    {
        $query = $this->query($organization, $filter);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $timeEntries = $query->get();
        $timeEntries->load([
            'project:id,name',
            'task:id,name',
            'member:id,user_id',
            'member.user:id,name',
        ]);

        return $this->buildFromTimeEntries($organization, $timeEntries, $filter);
    }

    /**
     * @param  Collection<int, TimeEntry>  $timeEntries
     */
    public function buildFromTimeEntries(Organization $organization, Collection $timeEntries, BillableTimeFilter $filter): BillableTimeResult
    {
        $localization = LocalizationService::forOrganization($organization);
        $periodDescription = $this->translate('invoicing::invoice.period', [
            'start' => $localization->formatDate(CarbonImmutable::createFromFormat('Y-m-d', $filter->start, $filter->timezone)),
            'end' => $localization->formatDate(CarbonImmutable::createFromFormat('Y-m-d', $filter->end, $filter->timezone)),
        ]);

        /** @var array<string, array{name: string, description: string|null, unit_price: int, project_id: string|null, task_id: string|null, time_entry_ids: array<string>, seconds: int}> $groups */
        $groups = [];
        $totalSeconds = 0;
        $withoutRate = [];

        foreach ($timeEntries as $timeEntry) {
            assert($timeEntry->end !== null);
            $seconds = (int) abs($timeEntry->end->getTimestamp() - $timeEntry->start->getTimestamp());
            $totalSeconds += $seconds;
            $rate = $timeEntry->billable_rate;
            if ($rate === null) {
                $withoutRate[] = $timeEntry->getKey();
            }

            $projectName = $timeEntry->project->name ?? $this->translate('invoicing::invoice.no_project');
            $projectAndTaskName = $timeEntry->task !== null ? $projectName.' – '.$timeEntry->task->name : $projectName;

            [$groupKey, $name, $description, $projectId, $taskId] = match ($filter->grouping) {
                InvoiceTimeGrouping::Project => [
                    'p:'.($timeEntry->project_id ?? '-'),
                    $projectName,
                    $periodDescription,
                    $timeEntry->project_id,
                    null,
                ],
                InvoiceTimeGrouping::ProjectTask => [
                    'pt:'.($timeEntry->project_id ?? '-').':'.($timeEntry->task_id ?? '-'),
                    $projectAndTaskName,
                    $periodDescription,
                    $timeEntry->project_id,
                    $timeEntry->task_id,
                ],
                InvoiceTimeGrouping::Member => [
                    'm:'.$timeEntry->member_id,
                    $timeEntry->member->user->name,
                    $periodDescription,
                    null,
                    null,
                ],
                InvoiceTimeGrouping::TimeEntry => [
                    't:'.$timeEntry->getKey(),
                    $projectAndTaskName,
                    $this->timeEntryDescription($timeEntry, $localization, $filter->timezone),
                    $timeEntry->project_id,
                    $timeEntry->task_id,
                ],
            };
            $groupKey .= '|'.($rate ?? 'none');

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'name' => $name,
                    'description' => $description,
                    'unit_price' => $rate ?? 0,
                    'project_id' => $projectId,
                    'task_id' => $taskId,
                    'time_entry_ids' => [],
                    'seconds' => 0,
                ];
            }
            $groups[$groupKey]['time_entry_ids'][] = $timeEntry->getKey();
            $groups[$groupKey]['seconds'] += $seconds;
        }

        $groups = array_values($groups);
        if ($filter->grouping !== InvoiceTimeGrouping::TimeEntry) {
            // Sort by name and within the same name by the higher rate first (stable sort)
            usort($groups, fn (array $a, array $b): int => [$a['name'], -$a['unit_price']] <=> [$b['name'], -$b['unit_price']]);
        }

        $lines = array_map(fn (array $group): BillableTimeLine => new BillableTimeLine(
            name: mb_substr($group['name'], 0, 255),
            description: $group['description'],
            unitPrice: $group['unit_price'],
            quantity: $this->hours($group['seconds']),
            projectId: $group['project_id'],
            taskId: $group['task_id'],
            timeEntryIds: $group['time_entry_ids'],
            seconds: $group['seconds'],
        ), $groups);

        $warnings = [];
        if (count($withoutRate) > 0) {
            $warnings[] = [
                'key' => self::WARNING_WITHOUT_BILLABLE_RATE,
                'message' => $this->translate('invoicing::invoice.warnings.time_entries_without_billable_rate', ['count' => (string) count($withoutRate)]),
                'time_entry_ids' => $withoutRate,
            ];
        }

        return new BillableTimeResult($lines, $totalSeconds, $warnings);
    }

    /**
     * Seconds to hours with 4 decimal places.
     */
    public function hours(int $seconds): string
    {
        return (string) BigDecimal::of($seconds)->dividedBy(3600, 4, RoundingMode::HalfUp);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function translate(string $key, array $replace = []): string
    {
        $translation = __($key, $replace);

        return is_string($translation) ? $translation : $key;
    }

    private function timeEntryDescription(TimeEntry $timeEntry, LocalizationService $localization, string $timezone): string
    {
        $date = $localization->formatDate($timeEntry->start->copy()->timezone($timezone));
        $description = trim($timeEntry->description);

        return $description === '' ? $date : $date.': '.$description;
    }
}
