<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Api\V1;

use App\Models\Project;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceController;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Service\InvoicePdfRenderer;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(InvoiceController::class)]
class InvoiceEndpointTest extends InvoicingTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function validStorePayload(InvoiceRecipient $recipient, array $overrides = []): array
    {
        return array_merge([
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
            'currency' => 'EUR',
            'entries' => [
                [
                    'name' => 'Development',
                    'description' => 'November',
                    'unit_price' => 10000,
                    'quantity' => 10.5,
                ],
                [
                    'name' => 'Hosting',
                    'unit_price' => 2999,
                    'quantity' => 1,
                ],
            ],
        ], $overrides);
    }

    // ----- index -----

    public function test_index_endpoint_fails_if_user_has_no_permission_to_view_invoices(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_index_endpoint_returns_paginated_invoices_of_organization_ordered_by_date_desc(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Customer']);
        $old = Invoice::factory()->forRecipient($recipient)->create(['date' => '2026-01-01']);
        $new = Invoice::factory()->forRecipient($recipient)->sent()->create(['date' => '2026-03-01']);
        $middle = Invoice::factory()->forRecipient($recipient)->create(['date' => '2026-02-01']);
        Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJson(fn (AssertableJson $json) => $json
            ->has('data', 3)
            ->has('links')
            ->has('meta')
            ->where('data.0.id', $new->getKey())
            ->where('data.1.id', $middle->getKey())
            ->where('data.2.id', $old->getKey())
            ->has('data.0', fn (AssertableJson $json) => $json
                ->where('id', $new->getKey())
                ->where('organization_id', $data->organization->getKey())
                ->where('invoice_recipient_id', $recipient->getKey())
                ->where('reference', $new->reference)
                ->where('seller_name', $new->seller_name)
                ->where('recipient', 'Customer')
                ->where('status', 'sent')
                ->where('status_label', 'Sent')
                ->where('date', '2026-03-01')
                ->where('due_at', null)
                ->where('paid_date', null)
                ->hasAll(['currency', 'subtotal', 'total', 'created_at', 'updated_at'])
            )
        );
    }

    public function test_index_endpoint_can_filter_by_status_recipient_and_date(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $recipient = $this->createRecipient($data->organization);
        $otherRecipient = $this->createRecipient($data->organization);
        $draft = Invoice::factory()->forRecipient($recipient)->create(['date' => '2026-01-15']);
        $paid = Invoice::factory()->forRecipient($otherRecipient)->paid()->create(['date' => '2026-02-15']);
        Passport::actingAs($data->user);

        // Act
        $byStatus = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey(), 'status' => 'paid']));
        $byRecipient = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey(), 'invoice_recipient_id' => $recipient->getKey()]));
        $byDate = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey(), 'date_from' => '2026-02-01', 'date_to' => '2026-02-28']));

        // Assert
        $this->assertSame([$paid->getKey()], $byStatus->json('data.*.id'));
        $this->assertSame([$draft->getKey()], $byRecipient->json('data.*.id'));
        $this->assertSame([$paid->getKey()], $byDate->json('data.*.id'));
    }

    public function test_index_endpoint_fails_if_filter_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.index', [$data->organization->getKey(), 'status' => 'unknown']));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['status']);
    }

    // ----- store -----

    public function test_store_endpoint_fails_if_user_has_no_permission_to_create_invoices(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));

        // Assert
        $response->assertForbidden();
    }

    public function test_store_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $otherOrganizationRecipient = InvoiceRecipient::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $otherOrganizationRecipient->getKey(),
            'date' => '30.11.2026',
            'currency' => 'XXY',
            'tax_rate' => -1,
            'discount_type' => 'percentage',
            'discount_amount' => 10001,
            'billing_period_start' => '2026-11-30',
            'billing_period_end' => '2026-11-01',
            'seller_address_country' => 'Austria',
            'seller_logo' => 'no-image',
            'entries' => [
                ['name' => '', 'unit_price' => -1, 'quantity' => 'a lot'],
            ],
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors([
            'seller_name',
            'invoice_recipient_id',
            'date',
            'currency',
            'tax_rate',
            'discount_amount',
            'billing_period_end',
            'seller_address_country',
            'seller_logo',
            'entries.0.name',
            'entries.0.unit_price',
            'entries.0.quantity',
        ]);
    }

    public function test_store_endpoint_fails_if_recipient_is_archived(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = InvoiceRecipient::factory()->forOrganization($data->organization)->archived()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['invoice_recipient_id']);
    }

    public function test_store_endpoint_fails_if_reference_already_exists(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Invoice::factory()->forRecipient($recipient)->create(['reference' => '2026-0001']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'reference' => '2026-0001',
        ]));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['reference']);
    }

    public function test_store_endpoint_creates_draft_with_entries_totals_and_allocated_reference(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'tax_rate' => 2000,
            'discount_type' => 'percentage',
            'discount_amount' => 1000,
            'due_at' => '2026-12-14',
            'billing_period_start' => '2026-11-01',
            'billing_period_end' => '2026-11-30',
            'notes' => 'Thanks',
            'is_eu_reverse_charge' => false,
        ]));

        // Assert
        $this->assertResponseCode($response, 201);
        // subtotal = 105000 + 2999 = 107999; discount 10% = 10800 (half up); net = 97199; tax 20% = 19440 (19439.8); total = 116639
        $response->assertJson(fn (AssertableJson $json) => $json
            ->has('data', fn (AssertableJson $json) => $json
                ->where('reference', '2026-0001')
                ->where('status', 'draft')
                ->where('status_label', 'Draft')
                ->where('date', '2026-11-30')
                ->where('due_at', '2026-12-14')
                ->where('paid_date', null)
                ->where('billing_period_start', '2026-11-01')
                ->where('billing_period_end', '2026-11-30')
                ->where('seller_name', 'ACME GmbH')
                ->where('currency', 'EUR')
                ->where('tax_rate', 2000)
                ->where('discount_type', 'percentage')
                ->where('discount_amount', 1000)
                ->where('is_eu_reverse_charge', false)
                ->where('notes', 'Thanks')
                ->where('subtotal', 107999)
                ->where('discount_total', 10800)
                ->where('tax_total', 19440)
                ->where('total', 116639)
                ->where('recipient.id', $recipient->getKey())
                ->has('entries', 2)
                ->where('entries.0.name', 'Development')
                ->where('entries.0.quantity', 10.5)
                ->where('entries.0.order_index', 0)
                ->where('entries.0.line_total', 105000)
                ->where('entries.1.name', 'Hosting')
                ->where('entries.1.description', null)
                ->where('entries.1.order_index', 1)
                ->etc()
            )
        );
        $this->assertDatabaseHas(InvoiceReferenceCounter::class, [
            'organization_id' => $data->organization->getKey(),
            'year' => 2026,
            'last_number' => 1,
        ]);
    }

    public function test_store_endpoint_uses_defaults_of_invoice_settings_for_omitted_fields(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/settings.png', base64_decode(self::PNG_BASE64, true));
        InvoiceSetting::factory()->forOrganization($data->organization)->create([
            'seller_vatin' => 'ATU99999999',
            'tax_rate_default' => 2000,
            'due_days_default' => 14,
            'footer_default' => 'Footer',
            'notes_default' => 'Notes',
            'payment_iban_default' => 'AT611904300234573201',
            'payment_terms_default' => 'Net 14',
            'logo_path' => 'invoice-logos/settings.png',
            'reference_format' => 'RE{YY}-{SEQ:3}',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
            'currency' => 'EUR',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.reference', 'RE26-001');
        $response->assertJsonPath('data.seller_vatin', 'ATU99999999');
        $response->assertJsonPath('data.tax_rate', 2000);
        $response->assertJsonPath('data.due_at', '2026-12-14');
        $response->assertJsonPath('data.footer', 'Footer');
        $response->assertJsonPath('data.notes', 'Notes');
        $response->assertJsonPath('data.payment_iban', 'AT611904300234573201');
        $response->assertJsonPath('data.payment_terms', 'Net 14');
        $response->assertJsonPath('data.entries', []);
        $response->assertJsonPath('data.total', 0);
        $invoice = Invoice::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($invoice->seller_logo_path);
        $this->assertNotSame('invoice-logos/settings.png', $invoice->seller_logo_path);
        Storage::disk(config('filesystems.public'))->assertExists($invoice->seller_logo_path);
        $this->assertNotNull($response->json('data.seller_logo_url'));
    }

    public function test_store_endpoint_with_explicit_reference_advances_the_counter(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response1 = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, ['reference' => '2026-0042']));
        $response2 = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));
        $response3 = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, ['reference' => 'CUSTOM-1']));

        // Assert
        $this->assertResponseCode($response1, 201);
        $response1->assertJsonPath('data.reference', '2026-0042');
        $response2->assertJsonPath('data.reference', '2026-0043');
        $response3->assertJsonPath('data.reference', 'CUSTOM-1');
    }

    public function test_store_endpoint_links_time_entries_given_by_id(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        $recipient = $this->createRecipient($data->organization);
        $timeEntry1 = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000);
        $timeEntry2 = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 1800, 12000);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'entries' => [
                [
                    'name' => 'Development',
                    'unit_price' => 10000,
                    'quantity' => 1.5,
                    'time_entry_ids' => [$timeEntry1->getKey(), $timeEntry2->getKey()],
                ],
            ],
        ]));

        // Assert
        $this->assertResponseCode($response, 201);
        $this->assertEqualsCanonicalizing([$timeEntry1->getKey(), $timeEntry2->getKey()], $response->json('data.entries.0.time_entry_ids'));
        $link = InvoiceEntryTimeEntry::query()->where('time_entry_id', $timeEntry2->getKey())->firstOrFail();
        $this->assertSame(1800, $link->seconds);
        $this->assertSame(12000, $link->billable_rate);
        $this->assertSame($response->json('data.id'), $link->invoice_id);
    }

    public function test_store_endpoint_fails_if_time_entries_are_used_without_permission_to_view_all_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'time_entries' => ['start' => '2026-11-01', 'end' => '2026-11-30'],
        ]));

        // Assert
        $response->assertForbidden();
    }

    public function test_store_endpoint_fails_if_time_entries_are_already_invoiced(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        $recipient = $this->createRecipient($data->organization);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $otherInvoice = $this->createInvoice($data->organization, ['invoice_recipient_id' => $recipient->getKey()]);
        $this->linkTimeEntries($otherInvoice, [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'entries' => [
                ['name' => 'Dev', 'unit_price' => 10000, 'quantity' => 1, 'time_entry_ids' => [$timeEntry->getKey()]],
            ],
        ]));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['entries.0.time_entry_ids']);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_store_endpoint_fails_if_time_entry_is_not_invoiceable(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        $recipient = $this->createRecipient($data->organization);
        $notBillable = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, null, null, ['billable' => false]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'entries' => [
                ['name' => 'Dev', 'unit_price' => 10000, 'quantity' => 1, 'time_entry_ids' => [$notBillable->getKey()]],
            ],
        ]));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['entries.0.time_entry_ids']);
    }

    public function test_store_endpoint_builds_lines_from_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        $data->user->timezone = 'UTC';
        $data->user->save();
        $recipient = $this->createRecipient($data->organization);
        $project = Project::factory()->forOrganization($data->organization)->create(['name' => 'Website']);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 5400, 10000, $project);
        $this->createBillableTimeEntry($data->member, Carbon::create(2026, 12, 3, 9), 5400, 10000, $project);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient, [
            'entries' => [],
            'time_entries' => [
                'start' => '2026-11-01',
                'end' => '2026-11-30',
                'group' => 'project',
            ],
        ]));

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonCount(1, 'data.entries');
        $response->assertJsonPath('data.entries.0.name', 'Website');
        $response->assertJsonPath('data.entries.0.unit_price', 10000);
        $response->assertJsonPath('data.entries.0.quantity', 2.5);
        $response->assertJsonPath('data.entries.0.project_id', $project->getKey());
        $response->assertJsonPath('data.billing_period_start', '2026-11-01');
        $response->assertJsonPath('data.billing_period_end', '2026-11-30');
        $response->assertJsonPath('data.subtotal', 25000);
        $this->assertCount(2, $response->json('data.entries.0.time_entry_ids'));
    }

    // ----- show -----

    public function test_show_endpoint_fails_if_invoice_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.show', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_show_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.show', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_show_endpoint_returns_detailed_invoice_with_entries_ordered_by_order_index(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization, [], [
            ['name' => 'Second', 'unit_price' => 100, 'quantity' => '1', 'order_index' => 1],
            ['name' => 'First', 'unit_price' => 100, 'quantity' => '1', 'order_index' => 0],
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.show', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.id', $invoice->getKey());
        $response->assertJsonPath('data.entries.0.name', 'First');
        $response->assertJsonPath('data.entries.1.name', 'Second');
        $response->assertJsonPath('data.recipient.id', $invoice->invoice_recipient_id);
        $response->assertJsonStructure(['data' => [
            'id', 'organization_id', 'invoice_recipient_id', 'reference', 'seller_name', 'seller_vatin',
            'seller_address_line_1', 'seller_address_line_2', 'seller_address_line_3', 'seller_address_post_code',
            'seller_address_city', 'seller_address_country', 'seller_phone', 'seller_email', 'seller_logo_url',
            'recipient', 'paid_date', 'due_at', 'discount_type', 'discount_amount', 'tax_rate', 'payment_iban',
            'status', 'currency', 'date', 'footer', 'notes', 'payment_terms', 'is_eu_reverse_charge',
            'billing_period_start', 'billing_period_end', 'created_at', 'updated_at',
            'entries' => [['id', 'invoice_id', 'name', 'description', 'unit_price', 'quantity', 'order_index', 'created_at', 'updated_at']],
        ]]);
    }

    // ----- update -----

    public function test_update_endpoint_fails_if_invoice_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'notes' => 'Hello',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_update_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'notes' => 'Hello',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_update_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = $this->createInvoice($data->organization);
        $otherInvoiceEntry = InvoiceEntry::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'status' => 'archived',
            'seller_name' => null,
            'date' => 'yesterday',
            'entries' => [
                ['id' => $otherInvoiceEntry->getKey(), 'name' => 'X', 'unit_price' => 1, 'quantity' => 1],
            ],
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['status', 'seller_name', 'date', 'entries.0.id']);
    }

    public function test_update_endpoint_updates_draft_and_replaces_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
            'time-entries:view:all',
        ]);
        $invoice = $this->createInvoice($data->organization);
        $keep = InvoiceEntry::factory()->forInvoice($invoice)->create(['name' => 'Keep', 'order_index' => 0, 'unit_price' => 100, 'quantity' => '1']);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $remove = $this->linkTimeEntries($invoice, [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'seller_name' => 'New seller',
            'tax_rate' => 1000,
            'discount_type' => 'fixed',
            'discount_amount' => 500,
            'entries' => [
                ['name' => 'New first', 'unit_price' => 1000, 'quantity' => 2],
                ['id' => $keep->getKey(), 'name' => 'Kept and renamed', 'unit_price' => 100, 'quantity' => 1],
            ],
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.seller_name', 'New seller');
        $response->assertJsonCount(2, 'data.entries');
        $response->assertJsonPath('data.entries.0.name', 'New first');
        $response->assertJsonPath('data.entries.1.id', $keep->getKey());
        $response->assertJsonPath('data.entries.1.name', 'Kept and renamed');
        $response->assertJsonPath('data.entries.1.order_index', 1);
        // subtotal 2100 - 500 = 1600 + 10% tax 160 = 1760
        $response->assertJsonPath('data.subtotal', 2100);
        $response->assertJsonPath('data.discount_total', 500);
        $response->assertJsonPath('data.tax_total', 160);
        $response->assertJsonPath('data.total', 1760);
        $this->assertDatabaseMissing(InvoiceEntry::class, ['id' => $remove->getKey()]);
        // The time entry of the removed entry is free again
        $this->assertDatabaseMissing(InvoiceEntryTimeEntry::class, ['time_entry_id' => $timeEntry->getKey()]);
    }

    public function test_update_endpoint_can_move_time_entries_between_entries_and_append_lines_from_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
            'time-entries:view:all',
        ]);
        $data->user->timezone = 'UTC';
        $data->user->save();
        $invoice = $this->createInvoice($data->organization);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $newTimeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 5, 9), 7200, 5000);
        $entryA = $this->linkTimeEntries($invoice, [$timeEntry]);
        $entryB = InvoiceEntry::factory()->forInvoice($invoice)->create(['order_index' => 1]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'entries' => [
                ['id' => $entryB->getKey(), 'name' => 'B', 'unit_price' => 100, 'quantity' => 1, 'time_entry_ids' => [$timeEntry->getKey()]],
                ['id' => $entryA->getKey(), 'name' => 'A', 'unit_price' => 100, 'quantity' => 1, 'time_entry_ids' => []],
            ],
            'time_entries' => ['start' => '2026-11-01', 'end' => '2026-11-30', 'group' => 'time_entry'],
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonCount(3, 'data.entries');
        $response->assertJsonPath('data.entries.0.time_entry_ids', [$timeEntry->getKey()]);
        $response->assertJsonPath('data.entries.1.time_entry_ids', []);
        $response->assertJsonPath('data.entries.2.time_entry_ids', [$newTimeEntry->getKey()]);
        $response->assertJsonPath('data.entries.2.unit_price', 5000);
        $response->assertJsonPath('data.entries.2.quantity', 2);
        $response->assertJsonPath('data.entries.2.order_index', 2);
    }

    public function test_update_endpoint_fails_if_content_of_non_draft_invoice_is_changed(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Sent, 'seller_name' => 'Seller']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'seller_name' => 'Other seller',
        ]);

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'invoice_is_not_editable');
        $this->assertSame('Seller', $invoice->refresh()->seller_name);
    }

    public function test_update_endpoint_allows_notes_due_date_and_unchanged_fields_on_non_draft_invoice(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = $this->createInvoice($data->organization, [
            'status' => InvoiceStatus::Sent,
            'seller_name' => 'Seller',
            'date' => '2026-11-30',
            'tax_rate' => 2000,
            'discount_type' => InvoiceDiscountType::Fixed,
        ], [
            ['name' => 'Line', 'unit_price' => 1000, 'quantity' => '1.5'],
        ]);
        $entry = $invoice->entries()->firstOrFail();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), [
            'seller_name' => 'Seller',
            'date' => '2026-11-30',
            'tax_rate' => 2000,
            'discount_type' => 'fixed',
            'reference' => $invoice->reference,
            'is_eu_reverse_charge' => false,
            'seller_logo' => null,
            'entries' => [
                ['id' => $entry->getKey(), 'name' => 'Line', 'description' => null, 'unit_price' => 1000, 'quantity' => 1.5],
            ],
            'notes' => 'Paid by bank transfer',
            'due_at' => '2027-01-15',
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.notes', 'Paid by bank transfer');
        $response->assertJsonPath('data.due_at', '2027-01-15');
        $response->assertJsonPath('data.status', 'sent');
    }

    public function test_update_endpoint_status_transitions_set_sent_at_and_paid_date(): void
    {
        // Arrange
        $this->travelTo(Carbon::create(2026, 12, 1, 10));
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);
        $url = route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]);

        // Act
        $sent = $this->putJson($url, ['status' => 'sent']);
        $paid = $this->putJson($url, ['status' => 'paid']);
        $backToSent = $this->putJson($url, ['status' => 'sent']);
        $paidWithDate = $this->putJson($url, ['status' => 'paid', 'paid_date' => '2026-11-28']);

        // Assert
        $this->assertResponseCode($sent, 200);
        $sent->assertJsonPath('data.status', 'sent');
        $sent->assertJsonPath('data.sent_at', '2026-12-01T10:00:00Z');
        $paid->assertJsonPath('data.status', 'paid');
        $paid->assertJsonPath('data.paid_date', '2026-12-01');
        $backToSent->assertJsonPath('data.status', 'sent');
        $backToSent->assertJsonPath('data.paid_date', null);
        $paidWithDate->assertJsonPath('data.paid_date', '2026-11-28');
    }

    public function test_update_endpoint_fails_if_status_transition_is_not_allowed(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $cancelled = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Cancelled]);
        $sent = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Sent]);
        Passport::actingAs($data->user);

        // Act
        $responseCancelled = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $cancelled->getKey()]), ['status' => 'sent']);
        $responseSent = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $sent->getKey()]), ['status' => 'draft']);

        // Assert
        $this->assertResponseCode($responseCancelled, 400);
        $responseCancelled->assertJsonPath('key', 'invoice_status_transition_not_allowed');
        $this->assertResponseCode($responseSent, 400);
        $responseSent->assertJsonPath('key', 'invoice_status_transition_not_allowed');
    }

    public function test_update_endpoint_cancelling_frees_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $invoice = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Sent]);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($invoice, [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $invoice->getKey()]), ['status' => 'cancelled']);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseMissing(InvoiceEntryTimeEntry::class, ['time_entry_id' => $timeEntry->getKey()]);
    }

    // ----- destroy -----

    public function test_destroy_endpoint_fails_if_invoice_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:delete',
        ]);
        $invoice = Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoices.destroy', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_destroy_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoices.destroy', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_destroy_endpoint_fails_if_invoice_is_not_a_draft(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:delete',
        ]);
        $invoice = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Paid]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoices.destroy', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'invoice_can_not_be_deleted');
        $this->assertDatabaseHas(Invoice::class, ['id' => $invoice->getKey()]);
    }

    public function test_destroy_endpoint_deletes_draft_frees_time_entries_and_gives_back_the_latest_number(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'invoices:delete',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);
        $first = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));
        $second = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));
        $invoice = Invoice::query()->findOrFail($second->json('data.id'));
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($invoice, [$timeEntry]);

        // Act
        $response = $this->deleteJson(route('api.v1.invoices.destroy', [$data->organization->getKey(), $invoice->getKey()]));
        $third = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $this->validStorePayload($recipient));

        // Assert
        $this->assertResponseCode($response, 204);
        $first->assertJsonPath('data.reference', '2026-0001');
        $second->assertJsonPath('data.reference', '2026-0002');
        $this->assertDatabaseMissing(Invoice::class, ['id' => $invoice->getKey()]);
        $this->assertDatabaseMissing(InvoiceEntry::class, ['invoice_id' => $invoice->getKey()]);
        $this->assertDatabaseMissing(InvoiceEntryTimeEntry::class, ['time_entry_id' => $timeEntry->getKey()]);
        $third->assertJsonPath('data.reference', '2026-0002');
    }

    // ----- copy -----

    public function test_copy_endpoint_fails_if_invoice_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $invoice = Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.copy', [$data->organization->getKey(), $invoice->getKey()]), [
            'reference' => 'COPY-1',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_copy_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.copy', [$data->organization->getKey(), $invoice->getKey()]), [
            'reference' => 'COPY-1',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_copy_endpoint_fails_if_reference_already_exists(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $invoice = $this->createInvoice($data->organization, ['reference' => 'EXISTING']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.copy', [$data->organization->getKey(), $invoice->getKey()]), [
            'reference' => 'EXISTING',
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['reference']);
    }

    public function test_copy_endpoint_creates_new_draft_dated_today_without_time_entry_links(): void
    {
        // Arrange
        $this->travelTo(Carbon::create(2026, 12, 3, 10));
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $invoice = $this->createInvoice($data->organization, [
            'status' => InvoiceStatus::Paid,
            'date' => '2026-11-01',
            'due_at' => '2026-11-15',
            'paid_date' => '2026-11-10',
            'notes' => 'Original notes',
            'total' => 2000,
        ], [
            ['name' => 'Line', 'unit_price' => 1000, 'quantity' => '2'],
        ]);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($invoice, [$timeEntry]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.copy', [$data->organization->getKey(), $invoice->getKey()]), [
            'reference' => 'COPY-1',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $this->assertNotSame($invoice->getKey(), $response->json('data.id'));
        $response->assertJsonPath('data.reference', 'COPY-1');
        $response->assertJsonPath('data.status', 'draft');
        $response->assertJsonPath('data.date', '2026-12-03');
        $response->assertJsonPath('data.due_at', '2026-12-17');
        $response->assertJsonPath('data.paid_date', null);
        $response->assertJsonPath('data.notes', 'Original notes');
        $response->assertJsonCount(2, 'data.entries');
        foreach ($response->json('data.entries') as $entry) {
            $this->assertSame([], $entry['time_entry_ids']);
        }
        $this->assertSame(1, InvoiceEntryTimeEntry::query()->count());
    }

    // ----- download -----

    public function test_download_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), [
            'with_e_invoice' => false,
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_download_endpoint_fails_if_invoice_belongs_to_other_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = Invoice::factory()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), [
            'with_e_invoice' => false,
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_download_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), []);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['with_e_invoice']);
    }

    public function test_download_endpoint_fails_if_e_invoice_is_requested(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), [
            'with_e_invoice' => true,
        ]);

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'e_invoicing_not_available');
    }

    public function test_download_endpoint_fails_if_pdf_renderer_is_not_configured(): void
    {
        // Arrange
        config(['services.gotenberg.url' => null]);
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), [
            'with_e_invoice' => false,
        ]);

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'pdf_renderer_is_not_configured');
    }

    public function test_download_endpoint_renders_pdf_and_returns_temporary_download_link(): void
    {
        // Arrange
        $this->mockPrivateStorage();
        $history = [];
        $client = $this->fakeGotenbergClient($history);
        $this->app->instance(InvoicePdfRenderer::class, app(InvoicePdfRenderer::class)->withHttpClient($client));
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization, ['reference' => 'RE 2026/0001'], [
            ['name' => 'Consulting', 'unit_price' => 15000, 'quantity' => '2'],
        ]);
        $getOptions = $this->captureTemporaryUrlOptions();
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]), [
            'with_e_invoice' => false,
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $invoice->refresh();
        $this->assertNotNull($invoice->pdf_path);
        $this->assertStringStartsWith('invoices/'.$data->organization->getKey().'/RE-2026-0001-', $invoice->pdf_path);
        $response->assertJsonPath('download_link', 'https://storage.fake/'.$invoice->pdf_path);
        $this->assertSame(['ResponseContentDisposition' => 'attachment; filename="RE-2026-0001.pdf"'], $getOptions());
        Storage::disk(config('filesystems.private'))->assertExists($invoice->pdf_path);
        $this->assertCount(1, $history);
        $this->assertSame('http://gotenberg.test/forms/chromium/convert/html', (string) $history[0]['request']->getUri());
        $body = (string) $history[0]['request']->getBody();
        $this->assertStringContainsString('Consulting', $body);
        $this->assertStringContainsString('RE 2026/0001', $body);
    }

    public function test_download_endpoint_reuses_stored_pdf_of_non_draft_invoice(): void
    {
        // Arrange
        $this->mockPrivateStorage();
        $history = [];
        $client = $this->fakeGotenbergClient($history);
        $this->app->instance(InvoicePdfRenderer::class, app(InvoicePdfRenderer::class)->withHttpClient($client));
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization, ['status' => InvoiceStatus::Sent]);
        Passport::actingAs($data->user);
        $url = route('api.v1.invoices.download', [$data->organization->getKey(), $invoice->getKey()]);

        // Act
        $first = $this->postJson($url, ['with_e_invoice' => false]);
        $second = $this->postJson($url, ['with_e_invoice' => false]);

        // Assert
        $this->assertResponseCode($first, 200);
        $this->assertResponseCode($second, 200);
        $this->assertCount(1, $history);
    }

    public function test_download_e_invoice_endpoint_fails_if_user_has_no_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:view',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download-e-invoice', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_download_e_invoice_endpoint_returns_not_available_error(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:download',
        ]);
        $invoice = $this->createInvoice($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.download-e-invoice', [$data->organization->getKey(), $invoice->getKey()]));

        // Assert
        $this->assertResponseCode($response, 400);
        $response->assertJsonPath('key', 'e_invoicing_not_available');
        $response->assertJsonPath('error', true);
    }

    // ----- billable time -----

    public function test_billable_time_endpoint_fails_without_permission_to_view_all_time_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.billable-time', [$data->organization->getKey(), 'start' => '2026-11-01', 'end' => '2026-11-30']));

        // Assert
        $response->assertForbidden();
    }

    public function test_billable_time_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.billable-time', [$data->organization->getKey(), 'start' => '2026-11-30', 'end' => '2026-11-01', 'group' => 'tag']));

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['end', 'group']);
    }

    public function test_billable_time_endpoint_returns_suggested_entries(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'time-entries:view:all',
        ]);
        $data->user->timezone = 'UTC';
        $data->user->save();
        $project = Project::factory()->forOrganization($data->organization)->create(['name' => 'Website']);
        $timeEntry1 = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600, 10000, $project);
        $timeEntry2 = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 3, 9), 1800, null, $project);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoices.billable-time', [$data->organization->getKey(), 'start' => '2026-11-01', 'end' => '2026-11-30']));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.total_seconds', 5400);
        $response->assertJsonCount(2, 'data.entries');
        $response->assertJsonPath('data.entries.0.name', 'Website');
        $response->assertJsonPath('data.entries.0.unit_price', 10000);
        $response->assertJsonPath('data.entries.0.quantity', 1);
        $response->assertJsonPath('data.entries.0.seconds', 3600);
        $response->assertJsonPath('data.entries.0.project_id', $project->getKey());
        $response->assertJsonPath('data.entries.0.time_entry_ids', [$timeEntry1->getKey()]);
        $response->assertJsonPath('data.entries.1.unit_price', 0);
        $response->assertJsonPath('data.entries.1.quantity', 0.5);
        $response->assertJsonPath('data.warnings.0.key', 'time_entries_without_billable_rate');
        $response->assertJsonPath('data.warnings.0.time_entry_ids', [$timeEntry2->getKey()]);
    }
}
