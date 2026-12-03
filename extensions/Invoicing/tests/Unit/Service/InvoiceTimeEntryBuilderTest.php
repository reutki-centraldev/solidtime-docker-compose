<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Service;

use App\Enums\Role;
use App\Enums\TimeEntryType;
use App\Models\Client;
use App\Models\Member;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Extensions\Invoicing\App\Enums\InvoiceTimeGrouping;
use Extensions\Invoicing\App\Service\BillableTimeFilter;
use Extensions\Invoicing\App\Service\BillableTimeLine;
use Extensions\Invoicing\App\Service\InvoiceTimeEntryBuilder;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InvoiceTimeEntryBuilder::class)]
class InvoiceTimeEntryBuilderTest extends InvoicingTestCase
{
    private function filter(InvoiceTimeGrouping $grouping = InvoiceTimeGrouping::Project, ?string $clientId = null, ?array $projectIds = null, string $timezone = 'UTC'): BillableTimeFilter
    {
        return new BillableTimeFilter('2026-11-01', '2026-11-30', $timezone, $clientId, $projectIds, $grouping);
    }

    /**
     * @param  array<BillableTimeLine>  $lines
     * @return array<array{string, int, string, int}>
     */
    private function summary(array $lines): array
    {
        return array_map(fn (BillableTimeLine $line): array => [$line->name, $line->unitPrice, $line->quantity, count($line->timeEntryIds)], $lines);
    }

    public function test_build_only_uses_stopped_billable_work_time_entries_in_period_that_are_not_invoiced(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $organization = $data->organization;
        $project = Project::factory()->forOrganization($organization)->create(['name' => 'Project']);
        $included = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 15, 9), 3600, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 15, 9), 3600, 10000, $project, ['billable' => false]);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 10, 31, 23), 3600, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 12, 1, 0), 3600, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 15, 9), 3600, 10000, $project, ['end' => null]);
        $break = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 15, 12), 1800, null, null);
        $break->type = TimeEntryType::Break;
        $break->save();
        $invoiced = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 16, 9), 3600, 10000, $project);
        $this->linkTimeEntries($this->createInvoice($organization), [$invoiced]);
        $otherOrganizationMember = Member::factory()->create();
        $this->createBillableTimeEntry($otherOrganizationMember, Carbon::create(2026, 11, 15, 9), 3600);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($organization, $this->filter());

        // Assert
        $this->assertCount(1, $result->lines);
        $this->assertSame([$included->getKey()], $result->lines[0]->timeEntryIds);
        $this->assertSame(3600, $result->totalSeconds);
    }

    public function test_build_interprets_the_period_in_the_given_timezone(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        // 2026-10-31 23:30 UTC is 2026-11-01 00:30 in Vienna
        $inVienna = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 10, 31, 23, 30), 600);
        // 2026-11-30 23:30 UTC is 2026-12-01 00:30 in Vienna
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 30, 23, 30), 600);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter(timezone: 'Europe/Vienna'));

        // Assert
        $this->assertSame([$inVienna->getKey()], $result->lines[0]->timeEntryIds);
    }

    public function test_build_groups_by_project_and_splits_by_billable_rate(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $projectA = Project::factory()->forOrganization($data->organization)->create(['name' => 'A project']);
        $projectB = Project::factory()->forOrganization($data->organization)->create(['name' => 'B project']);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $projectB);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 1800, 10000, $projectB);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 4, 9), 3600, 12000, $projectB);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 5, 9), 1200, 8000, $projectA);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 6, 9), 900, 8000, null);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter());

        // Assert
        $this->assertSame([
            ['A project', 8000, '0.3333', 1],
            ['B project', 12000, '1.0000', 1],
            ['B project', 10000, '1.5000', 2],
            ['No project', 8000, '0.2500', 1],
        ], $this->summary($result->lines));
        $this->assertSame($projectA->getKey(), $result->lines[0]->projectId);
        $this->assertNull($result->lines[0]->taskId);
        $this->assertSame([], $result->warnings);
        $this->assertSame(11100, $result->totalSeconds);
    }

    public function test_build_groups_by_project_and_task(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $project = Project::factory()->forOrganization($data->organization)->create(['name' => 'Website']);
        $task = Task::factory()->forOrganization($data->organization)->forProject($project)->create(['name' => 'Design']);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 3600, 10000, $project, ['task_id' => $task->getKey()]);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter(InvoiceTimeGrouping::ProjectTask));

        // Assert
        $this->assertSame([
            ['Website', 10000, '1.0000', 1],
            ['Website – Design', 10000, '1.0000', 1],
        ], $this->summary($result->lines));
        $this->assertSame($task->getKey(), $result->lines[1]->taskId);
    }

    public function test_build_groups_by_member(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $data->owner->name = 'Alice';
        $data->owner->save();
        $bob = User::factory()->create(['name' => 'Bob']);
        $bobMember = Member::factory()->forUser($bob)->forOrganization($data->organization)->create();
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000);
        $this->createBillableTimeEntry($bobMember, Carbon::create(2026, 11, 2, 9), 7200, 10000);
        $this->createBillableTimeEntry($bobMember, Carbon::create(2026, 11, 3, 9), 3600, 10000);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter(InvoiceTimeGrouping::Member));

        // Assert
        $this->assertSame([
            ['Alice', 10000, '1.0000', 1],
            ['Bob', 10000, '3.0000', 2],
        ], $this->summary($result->lines));
        $this->assertStringContainsString('–', (string) $result->lines[0]->description);
    }

    public function test_build_with_time_entry_grouping_creates_one_line_per_time_entry_with_description(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $project = Project::factory()->forOrganization($data->organization)->create(['name' => 'Website']);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 1800, 10000, $project, ['description' => 'Second']);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $project, ['description' => 'First']);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter(InvoiceTimeGrouping::TimeEntry));

        // Assert
        $this->assertCount(2, $result->lines);
        $this->assertStringEndsWith('First', (string) $result->lines[0]->description);
        $this->assertStringEndsWith('Second', (string) $result->lines[1]->description);
        $this->assertSame('Website', $result->lines[0]->name);
    }

    public function test_build_filters_by_client_and_projects(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $client = Client::factory()->forOrganization($data->organization)->create();
        $clientProject = Project::factory()->forOrganization($data->organization)->forClient($client)->create();
        $otherProject = Project::factory()->forOrganization($data->organization)->create();
        $clientEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $clientProject);
        $otherEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $otherProject);
        $builder = app(InvoiceTimeEntryBuilder::class);

        // Act
        $byClient = $builder->build($data->organization, $this->filter(clientId: $client->getKey()));
        $byProject = $builder->build($data->organization, $this->filter(projectIds: [$otherProject->getKey()]));

        // Assert
        $this->assertSame([$clientEntry->getKey()], $byClient->lines[0]->timeEntryIds);
        $this->assertCount(1, $byClient->lines);
        $this->assertSame([$otherEntry->getKey()], $byProject->lines[0]->timeEntryIds);
        $this->assertCount(1, $byProject->lines);
    }

    public function test_build_warns_about_time_entries_without_billable_rate_and_uses_price_zero(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $withoutRate = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, null);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 11), 3600, 5000);

        // Act
        $result = app(InvoiceTimeEntryBuilder::class)->build($data->organization, $this->filter());

        // Assert
        $this->assertSame([
            ['No project', 5000, '1.0000', 1],
            ['No project', 0, '1.0000', 1],
        ], $this->summary($result->lines));
        $this->assertCount(1, $result->warnings);
        $this->assertSame(InvoiceTimeEntryBuilder::WARNING_WITHOUT_BILLABLE_RATE, $result->warnings[0]['key']);
        $this->assertSame([$withoutRate->getKey()], $result->warnings[0]['time_entry_ids']);
    }
}
