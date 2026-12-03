<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Observers;

use App\Enums\Role;
use App\Models\Member;
use App\Models\Project;
use App\Models\TimeEntry;
use Extensions\Invoicing\App\Exceptions\Api\TimeEntryIsInvoiced;
use Extensions\Invoicing\App\Observers\InvoicedTimeEntryObserver;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Carbon;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InvoicedTimeEntryObserver::class)]
class InvoicedTimeEntryObserverTest extends InvoicingTestCase
{
    public function test_updating_locked_fields_of_invoiced_time_entry_via_api_fails(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($this->createInvoice($data->organization), [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.time-entries.update', [$data->organization->getKey(), $timeEntry->getKey()]), [
            'end' => Carbon::create(2026, 11, 2, 12)->toIso8601ZuluString(),
        ]);

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'time_entry_is_invoiced');
        $this->assertSame(3600, (int) $timeEntry->refresh()->getDuration()?->totalSeconds);
    }

    public function test_updating_description_of_invoiced_time_entry_is_allowed(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($this->createInvoice($data->organization), [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.time-entries.update', [$data->organization->getKey(), $timeEntry->getKey()]), [
            'description' => 'New description',
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $this->assertSame('New description', $timeEntry->refresh()->description);
    }

    public function test_deleting_invoiced_time_entry_via_api_fails(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($this->createInvoice($data->organization), [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.time-entries.destroy', [$data->organization->getKey(), $timeEntry->getKey()]));

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'time_entry_is_invoiced');
        $this->assertDatabaseHas(TimeEntry::class, ['id' => $timeEntry->getKey()]);
    }

    public function test_model_changes_of_locked_fields_are_blocked_and_other_time_entries_are_not_affected(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $project = Project::factory()->forOrganization($data->organization)->create();
        $invoiced = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $notInvoiced = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 3600);
        $this->linkTimeEntries($this->createInvoice($data->organization), [$invoiced]);

        // Act
        $notInvoiced->project_id = $project->getKey();
        $notInvoiced->save();
        $exception = null;
        try {
            $invoiced->billable = false;
            $invoiced->save();
        } catch (TimeEntryIsInvoiced $exception) {
        }

        // Assert
        $this->assertNotNull($exception);
        $this->assertSame($project->getKey(), $notInvoiced->refresh()->project_id);
        $this->assertTrue($invoiced->refresh()->billable);
    }

    public function test_bulk_deletion_of_invoiced_time_entries_via_member_removal_returns_api_error(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $employee = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        $timeEntry = $this->createBillableTimeEntry($employee, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($this->createInvoice($data->organization), [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.members.destroy', [$data->organization->getKey(), $employee->getKey(), 'delete_related' => 'true']));

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'time_entry_is_invoiced');
        // Note: The failed statement aborted the surrounding test transaction, therefore the database can not be checked here
    }
}
