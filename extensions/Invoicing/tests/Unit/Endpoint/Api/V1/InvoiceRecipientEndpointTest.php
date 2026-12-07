<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Api\V1;

use App\Models\Client;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceRecipientController;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(InvoiceRecipientController::class)]
class InvoiceRecipientEndpointTest extends InvoicingTestCase
{
    public function test_index_endpoint_fails_if_user_has_no_permission_to_view_invoice_recipients(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_index_endpoint_returns_paginated_recipients_of_organization_ordered_by_created_at_desc(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        InvoiceRecipient::factory()->forOrganization($data->organization)->randomCreatedAt()->createMany(3);
        $archived = InvoiceRecipient::factory()->forOrganization($data->organization)->archived()->create();
        $otherOrganizationRecipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $recipients = InvoiceRecipient::query()
            ->whereBelongsTo($data->organization, 'organization')
            ->orderBy('created_at', 'desc')
            ->orderBy('id')
            ->get();
        $response->assertJson(fn (AssertableJson $json) => $json
            ->has('data')
            ->has('links')
            ->has('meta')
            ->count('data', 4)
            ->where('data.0.id', $recipients->get(0)->getKey())
            ->where('data.3.id', $recipients->get(3)->getKey())
        );
        $this->assertNotContains($otherOrganizationRecipient->getKey(), $response->json('data.*.id'));
        $this->assertContains($archived->getKey(), $response->json('data.*.id'));
    }

    public function test_index_endpoint_can_filter_by_archived_and_client(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        $client = Client::factory()->forOrganization($data->organization)->create();
        $active = InvoiceRecipient::factory()->forOrganization($data->organization)->forClient($client)->create();
        $archived = InvoiceRecipient::factory()->forOrganization($data->organization)->archived()->create();
        Passport::actingAs($data->user);

        // Act
        $responseActive = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey(), 'archived' => 'false']));
        $responseArchived = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey(), 'archived' => 'true']));
        $responseClient = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey(), 'client_id' => $client->getKey()]));

        // Assert
        $this->assertSame([$active->getKey()], $responseActive->json('data.*.id'));
        $this->assertSame([$archived->getKey()], $responseArchived->json('data.*.id'));
        $this->assertSame([$active->getKey()], $responseClient->json('data.*.id'));
    }

    public function test_index_endpoint_returns_invoice_aggregates(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Invoice::factory()->forRecipient($recipient)->create();
        Invoice::factory()->forRecipient($recipient)->sent()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.index', [$data->organization->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.0.invoices_count', 2);
        $response->assertJsonPath('data.0.has_non_draft_invoices', true);
    }

    public function test_show_endpoint_fails_if_recipient_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        $recipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.show', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_show_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.show', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_show_endpoint_returns_recipient(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Customer Inc.']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-recipients.show', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJson(fn (AssertableJson $json) => $json
            ->has('data', fn (AssertableJson $json) => $json
                ->where('id', $recipient->getKey())
                ->where('organization_id', $data->organization->getKey())
                ->where('name', 'Customer Inc.')
                ->where('is_archived', false)
                ->where('archived_at', null)
                ->where('invoices_count', 0)
                ->where('has_non_draft_invoices', false)
                ->hasAll(['vatin', 'address_line_1', 'address_line_2', 'address_line_3', 'address_post_code', 'address_city', 'address_country', 'phone', 'email', 'client_id', 'currency_default', 'due_days_default', 'tax_rate_default', 'payment_iban_default', 'payment_terms_default', 'notes_default', 'footer_default', 'logo_url', 'layout_default', 'reference_format', 'created_at', 'updated_at'])
            )
        );
    }

    public function test_store_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), [
            'name' => 'Customer',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_store_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        $otherClient = Client::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), [
            'name' => '',
            'address_country' => 'Austria',
            'email' => 'invalid',
            'client_id' => $otherClient->getKey(),
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['name', 'address_country', 'email', 'client_id']);
    }

    public function test_store_endpoint_creates_recipient(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        $client = Client::factory()->forOrganization($data->organization)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), [
            'name' => 'Customer Inc.',
            'vatin' => 'DE123456789',
            'address_line_1' => 'Street 1',
            'address_post_code' => '10115',
            'address_city' => 'Berlin',
            'address_country' => 'DE',
            'email' => 'invoices@customer.test',
            'client_id' => $client->getKey(),
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.name', 'Customer Inc.');
        $response->assertJsonPath('data.address_country', 'DE');
        $response->assertJsonPath('data.address_line_2', null);
        $response->assertJsonPath('data.client_id', $client->getKey());
        $response->assertJsonPath('data.invoices_count', 0);
        $this->assertDatabaseHas(InvoiceRecipient::class, [
            'id' => $response->json('data.id'),
            'organization_id' => $data->organization->getKey(),
            'vatin' => 'DE123456789',
        ]);
    }

    public function test_update_endpoint_fails_if_recipient_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'New name',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_update_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'New name',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_update_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => str_repeat('a', 256),
            'is_archived' => 'maybe',
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['name', 'is_archived']);
    }

    public function test_update_endpoint_updates_recipient_and_archives_it(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'New name',
            'address_city' => null,
            'is_archived' => true,
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.name', 'New name');
        $response->assertJsonPath('data.address_city', null);
        $response->assertJsonPath('data.is_archived', true);
        $recipient->refresh();
        $this->assertNotNull($recipient->archived_at);
        $this->assertSame('New name', $recipient->name);
    }

    public function test_update_endpoint_fails_with_locked_error_if_recipient_has_non_draft_invoices_and_content_changes(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Old name']);
        Invoice::factory()->forRecipient($recipient)->sent()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'New name',
        ]);

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'invoice_recipient_is_locked');
        $this->assertSame('Old name', $recipient->refresh()->name);
    }

    public function test_update_endpoint_allows_archiving_locked_recipient_with_unchanged_content(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Name']);
        Invoice::factory()->forRecipient($recipient)->paid()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Name',
            'is_archived' => true,
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.is_archived', true);
        $response->assertJsonPath('data.has_non_draft_invoices', true);
    }

    public function test_update_endpoint_allows_changes_if_recipient_only_has_drafts(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Name']);
        Invoice::factory()->forRecipient($recipient)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Other name',
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.name', 'Other name');
    }

    public function test_duplicate_endpoint_fails_if_recipient_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        $recipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.duplicate', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Copy',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_duplicate_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.duplicate', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Copy',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_duplicate_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.duplicate', [$data->organization->getKey(), $recipient->getKey()]), []);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_duplicate_endpoint_creates_new_recipient_with_given_data_and_copies_omitted_fields(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        $recipient = $this->createRecipient($data->organization, [
            'name' => 'Customer',
            'address_city' => 'Berlin',
            'vatin' => 'DE1',
            'archived_at' => now(),
        ]);
        Invoice::factory()->forRecipient($recipient)->sent()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.duplicate', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Customer (new address)',
            'address_city' => 'Hamburg',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $this->assertNotSame($recipient->getKey(), $response->json('data.id'));
        $response->assertJsonPath('data.name', 'Customer (new address)');
        $response->assertJsonPath('data.address_city', 'Hamburg');
        $response->assertJsonPath('data.vatin', 'DE1');
        $response->assertJsonPath('data.is_archived', false);
        $response->assertJsonPath('data.invoices_count', 0);
        $this->assertSame('Berlin', $recipient->refresh()->address_city);
    }

    public function test_destroy_endpoint_fails_if_recipient_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:delete',
        ]);
        $recipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoice-recipients.destroy', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseHas(InvoiceRecipient::class, ['id' => $recipient->getKey()]);
    }

    public function test_destroy_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:view',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoice-recipients.destroy', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_destroy_endpoint_fails_if_recipient_is_used_by_invoices(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:delete',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Invoice::factory()->forRecipient($recipient)->create(['status' => InvoiceStatus::Draft]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoice-recipients.destroy', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'entity_still_in_use');
        $response->assertJsonPath('message', 'The invoice recipient is still used by a invoice and can not be deleted.');
    }

    public function test_destroy_endpoint_deletes_recipient(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:delete',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoice-recipients.destroy', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $this->assertResponseCode($response, 204);
        $this->assertDatabaseMissing(InvoiceRecipient::class, ['id' => $recipient->getKey()]);
    }
}
