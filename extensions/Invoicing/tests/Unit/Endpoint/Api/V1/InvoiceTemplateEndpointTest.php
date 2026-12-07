<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Api\V1;

use App\Models\Organization;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceController;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceRecipientController;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceSettingController;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Service\InvoicePdfRenderer;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Invoice templates of recipients (defaults for new invoices) and PDF layouts.
 */
#[UsesClass(InvoiceRecipientController::class)]
#[UsesClass(InvoiceController::class)]
#[UsesClass(InvoiceSettingController::class)]
class InvoiceTemplateEndpointTest extends InvoicingTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function templateAttributes(array $overrides = []): array
    {
        return array_merge([
            'currency_default' => 'USD',
            'due_days_default' => 30,
            'tax_rate_default' => 1000,
            'payment_iban_default' => 'DE89370400440532013000',
            'payment_terms_default' => 'Net 30',
            'notes_default' => 'Recipient notes',
            'footer_default' => 'Recipient footer',
            'layout_default' => 'compact',
            'reference_format' => 'ACME-{YYYY}-{SEQ:3}',
        ], $overrides);
    }

    private function createSettings(Organization $organization, array $attributes = []): InvoiceSetting
    {
        return InvoiceSetting::factory()->forOrganization($organization)->create(array_merge([
            'tax_rate_default' => 2000,
            'due_days_default' => 14,
            'footer_default' => 'Settings footer',
            'notes_default' => 'Settings notes',
            'payment_iban_default' => 'AT611904300234573201',
            'payment_terms_default' => 'Net 14',
            'reference_format' => '{YYYY}-{SEQ:4}',
            'layout_default' => null,
        ], $attributes));
    }

    // ----- recipients -----

    public function test_store_recipient_saves_template_and_logo(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), array_merge([
            'name' => 'Customer Inc.',
            'logo' => 'data:image/png;base64,'.self::PNG_BASE64,
        ], $this->templateAttributes()));

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.currency_default', 'USD');
        $response->assertJsonPath('data.due_days_default', 30);
        $response->assertJsonPath('data.tax_rate_default', 1000);
        $response->assertJsonPath('data.payment_iban_default', 'DE89370400440532013000');
        $response->assertJsonPath('data.payment_terms_default', 'Net 30');
        $response->assertJsonPath('data.notes_default', 'Recipient notes');
        $response->assertJsonPath('data.footer_default', 'Recipient footer');
        $response->assertJsonPath('data.layout_default', 'compact');
        $response->assertJsonPath('data.reference_format', 'ACME-{YYYY}-{SEQ:3}');
        $this->assertNotNull($response->json('data.logo_url'));
        $recipient = InvoiceRecipient::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($recipient->logo_path);
        Storage::disk(config('filesystems.public'))->assertExists($recipient->logo_path);
    }

    public function test_store_recipient_without_template_returns_null_template_fields(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), [
            'name' => 'Customer Inc.',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        foreach (['currency_default', 'due_days_default', 'tax_rate_default', 'payment_iban_default', 'payment_terms_default', 'notes_default', 'footer_default', 'logo_url', 'layout_default', 'reference_format'] as $field) {
            $response->assertJsonPath('data.'.$field, null);
        }
    }

    public function test_store_recipient_fails_if_template_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.store', [$data->organization->getKey()]), [
            'name' => 'Customer Inc.',
            'currency_default' => 'XXXX',
            'due_days_default' => -1,
            'tax_rate_default' => -5,
            'layout_default' => 'fancy',
            'reference_format' => 'NO-SEQUENCE',
            'logo' => 'not an image',
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['currency_default', 'due_days_default', 'tax_rate_default', 'layout_default', 'reference_format', 'logo']);
    }

    public function test_update_recipient_allows_template_changes_on_locked_recipient(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        $recipient = $this->createRecipient($data->organization, ['name' => 'Customer']);
        Invoice::factory()->forRecipient($recipient)->sent()->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), array_merge([
            'name' => 'Customer',
        ], $this->templateAttributes(['notes_default' => ''])));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.payment_terms_default', 'Net 30');
        $response->assertJsonPath('data.notes_default', null);
        $this->assertSame(30, $recipient->refresh()->due_days_default);
    }

    public function test_update_recipient_replaces_and_removes_logo(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/old.png', base64_decode(self::PNG_BASE64, true));
        $recipient = $this->createRecipient($data->organization, ['logo_path' => 'invoice-logos/old.png']);
        Passport::actingAs($data->user);

        // Act
        $replaceResponse = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => $recipient->name,
            'logo' => self::PNG_BASE64,
        ]);
        $newPath = $recipient->refresh()->logo_path;
        $removeResponse = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => $recipient->name,
            'logo' => null,
        ]);

        // Assert
        $this->assertResponseCode($replaceResponse, 200);
        $this->assertNotNull($newPath);
        $this->assertNotSame('invoice-logos/old.png', $newPath);
        Storage::disk(config('filesystems.public'))->assertMissing('invoice-logos/old.png');
        $this->assertResponseCode($removeResponse, 200);
        $removeResponse->assertJsonPath('data.logo_url', null);
        $this->assertNull($recipient->refresh()->logo_path);
        Storage::disk(config('filesystems.public'))->assertMissing($newPath);
    }

    public function test_update_recipient_without_logo_key_keeps_logo(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-recipients:update',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/keep.png', base64_decode(self::PNG_BASE64, true));
        $recipient = $this->createRecipient($data->organization, ['logo_path' => 'invoice-logos/keep.png']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-recipients.update', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Renamed',
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $this->assertSame('invoice-logos/keep.png', $recipient->refresh()->logo_path);
        Storage::disk(config('filesystems.public'))->assertExists('invoice-logos/keep.png');
    }

    public function test_duplicate_recipient_copies_template_and_logo_file(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-recipients:create',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/original.png', base64_decode(self::PNG_BASE64, true));
        $recipient = $this->createRecipient($data->organization, array_merge($this->templateAttributes(), [
            'logo_path' => 'invoice-logos/original.png',
        ]));
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoice-recipients.duplicate', [$data->organization->getKey(), $recipient->getKey()]), [
            'name' => 'Copy',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.payment_terms_default', 'Net 30');
        $response->assertJsonPath('data.layout_default', 'compact');
        $copy = InvoiceRecipient::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($copy->logo_path);
        $this->assertNotSame('invoice-logos/original.png', $copy->logo_path);
        Storage::disk(config('filesystems.public'))->assertExists($copy->logo_path);
        Storage::disk(config('filesystems.public'))->assertExists('invoice-logos/original.png');
    }

    public function test_destroy_recipient_deletes_template_logo(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-recipients:delete',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/recipient.png', base64_decode(self::PNG_BASE64, true));
        $recipient = $this->createRecipient($data->organization, ['logo_path' => 'invoice-logos/recipient.png']);
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.invoice-recipients.destroy', [$data->organization->getKey(), $recipient->getKey()]));

        // Assert
        $this->assertResponseCode($response, 204);
        Storage::disk(config('filesystems.public'))->assertMissing('invoice-logos/recipient.png');
    }

    // ----- settings -----

    public function test_settings_layout_default_can_be_set_and_reset(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-settings:view',
            'invoice-settings:update',
        ]);
        Passport::actingAs($data->user);

        // Act
        $setResponse = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'layout_default' => 'compact',
        ]);
        $resetResponse = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'layout_default' => null,
        ]);
        $invalidResponse = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'layout_default' => 'fancy',
        ]);

        // Assert
        $this->assertResponseCode($setResponse, 200);
        $setResponse->assertJsonPath('data.layout_default', 'compact');
        $resetResponse->assertJsonPath('data.layout_default', null);
        $this->assertResponseCode($invalidResponse, 422);
        $invalidResponse->assertJsonValidationErrors(['layout_default']);
    }

    // ----- invoices -----

    public function test_store_invoice_takes_omitted_fields_from_recipient_template_before_settings(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/settings.png', base64_decode(self::PNG_BASE64, true));
        Storage::disk(config('filesystems.public'))->put('invoice-logos/recipient.png', base64_decode(self::PNG_BASE64, true));
        $this->createSettings($data->organization, ['logo_path' => 'invoice-logos/settings.png']);
        $recipient = $this->createRecipient($data->organization, array_merge($this->templateAttributes(), [
            'logo_path' => 'invoice-logos/recipient.png',
        ]));
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.reference', 'ACME-2026-001');
        $response->assertJsonPath('data.currency', 'USD');
        $response->assertJsonPath('data.due_at', '2026-12-30');
        $response->assertJsonPath('data.tax_rate', 1000);
        $response->assertJsonPath('data.payment_iban', 'DE89370400440532013000');
        $response->assertJsonPath('data.payment_terms', 'Net 30');
        $response->assertJsonPath('data.notes', 'Recipient notes');
        $response->assertJsonPath('data.footer', 'Recipient footer');
        $response->assertJsonPath('data.layout', 'compact');
        $invoice = Invoice::query()->findOrFail($response->json('data.id'));
        $this->assertNotNull($invoice->seller_logo_path);
        $this->assertNotSame('invoice-logos/recipient.png', $invoice->seller_logo_path);
        $this->assertSame(
            Storage::disk(config('filesystems.public'))->get('invoice-logos/recipient.png'),
            Storage::disk(config('filesystems.public'))->get($invoice->seller_logo_path)
        );
    }

    public function test_store_invoice_falls_back_to_settings_for_empty_template_fields(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $data->organization->currency = 'CHF';
        $data->organization->save();
        $this->createSettings($data->organization, ['layout_default' => 'compact']);
        $recipient = $this->createRecipient($data->organization, [
            'payment_terms_default' => 'Recipient terms',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.reference', '2026-0001');
        $response->assertJsonPath('data.currency', 'CHF');
        $response->assertJsonPath('data.due_at', '2026-12-14');
        $response->assertJsonPath('data.tax_rate', 2000);
        $response->assertJsonPath('data.payment_terms', 'Recipient terms');
        $response->assertJsonPath('data.notes', 'Settings notes');
        $response->assertJsonPath('data.layout', 'compact');
    }

    public function test_store_invoice_explicit_values_win_over_template(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $this->createSettings($data->organization);
        $recipient = $this->createRecipient($data->organization, $this->templateAttributes());
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
            'currency' => 'EUR',
            'due_at' => null,
            'tax_rate' => 0,
            'notes' => null,
            'layout' => 'classic',
            'reference' => 'MANUAL-1',
        ]);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.currency', 'EUR');
        $response->assertJsonPath('data.due_at', null);
        $response->assertJsonPath('data.tax_rate', 0);
        $response->assertJsonPath('data.notes', null);
        $response->assertJsonPath('data.layout', 'classic');
        $response->assertJsonPath('data.reference', 'MANUAL-1');
        $response->assertJsonPath('data.payment_terms', 'Net 30');
    }

    public function test_store_invoice_fails_if_layout_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
            'layout' => 'fancy',
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['layout']);
    }

    public function test_recipient_reference_format_shares_the_yearly_sequence_of_the_organization(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
            'invoices:delete',
        ]);
        $this->createSettings($data->organization);
        $plain = $this->createRecipient($data->organization);
        $acme = $this->createRecipient($data->organization, ['reference_format' => 'ACME-{YYYY}-{SEQ:3}']);
        Passport::actingAs($data->user);
        $payload = fn (InvoiceRecipient $recipient): array => [
            'invoice_recipient_id' => $recipient->getKey(),
            'seller_name' => 'ACME GmbH',
            'date' => '2026-11-30',
            'currency' => 'EUR',
        ];

        // Act
        $first = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $payload($plain));
        $second = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $payload($acme));
        $deleteSecond = $this->deleteJson(route('api.v1.invoices.destroy', [$data->organization->getKey(), $second->json('data.id')]));
        $third = $this->postJson(route('api.v1.invoices.store', [$data->organization->getKey()]), $payload($acme));

        // Assert
        $first->assertJsonPath('data.reference', '2026-0001');
        $second->assertJsonPath('data.reference', 'ACME-2026-002');
        $this->assertResponseCode($deleteSecond, 204);
        $third->assertJsonPath('data.reference', 'ACME-2026-002');
        $this->assertDatabaseHas(InvoiceReferenceCounter::class, [
            'organization_id' => $data->organization->getKey(),
            'year' => 2026,
            'last_number' => 2,
        ]);
    }

    public function test_copy_invoice_keeps_layout_and_uses_reference_format_of_recipient(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:create',
        ]);
        $recipient = $this->createRecipient($data->organization, ['reference_format' => 'ACME-{YYYY}-{SEQ:3}']);
        $invoice = $this->createInvoice($data->organization, [
            'invoice_recipient_id' => $recipient->getKey(),
            'layout' => InvoiceLayout::Compact,
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.invoices.copy', [$data->organization->getKey(), $invoice->getKey()]), []);

        // Assert
        $this->assertResponseCode($response, 201);
        $response->assertJsonPath('data.layout', 'compact');
        $this->assertStringStartsWith('ACME-'.now()->year.'-', $response->json('data.reference'));
    }

    public function test_update_invoice_changes_layout_of_draft_but_not_of_sent_invoice(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoices:update',
        ]);
        $draft = $this->createInvoice($data->organization);
        $sent = Invoice::factory()->forOrganization($data->organization)->sent()->create();
        Passport::actingAs($data->user);

        // Act
        $draftResponse = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $draft->getKey()]), [
            'layout' => 'compact',
        ]);
        $sentResponse = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $sent->getKey()]), [
            'layout' => 'compact',
        ]);
        $sentUnchangedResponse = $this->putJson(route('api.v1.invoices.update', [$data->organization->getKey(), $sent->getKey()]), [
            'layout' => 'classic',
        ]);

        // Assert
        $this->assertResponseCode($draftResponse, 200);
        $draftResponse->assertJsonPath('data.layout', 'compact');
        $this->assertResponseCode($sentResponse, 400);
        $sentResponse->assertJsonPath('key', 'invoice_is_not_editable');
        $this->assertResponseCode($sentUnchangedResponse, 200);
    }

    public function test_pdf_html_uses_the_layout_of_the_invoice(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        $classic = $this->createInvoice($organization);
        $compact = $this->createInvoice($organization, ['layout' => InvoiceLayout::Compact]);

        // Act
        $classicHtml = app(InvoicePdfRenderer::class)->renderHtml($classic);
        $compactHtml = app(InvoicePdfRenderer::class)->renderHtml($compact);

        // Assert
        $this->assertStringContainsString('<body class="layout-classic">', $classicHtml);
        $this->assertStringContainsString('<body class="layout-compact">', $compactHtml);
    }
}
