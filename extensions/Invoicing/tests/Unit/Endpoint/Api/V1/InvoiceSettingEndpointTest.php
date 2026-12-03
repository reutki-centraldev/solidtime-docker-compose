<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Api\V1;

use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceSettingController;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(InvoiceSettingController::class)]
class InvoiceSettingEndpointTest extends InvoicingTestCase
{
    public function test_show_endpoint_fails_if_user_has_no_permission_to_view_invoice_settings(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-settings.show', [$data->organization->getKey()]));

        // Assert
        $response->assertForbidden();
    }

    public function test_show_endpoint_creates_settings_on_first_access_and_returns_next_reference(): void
    {
        // Arrange
        $this->travelTo(Carbon::create(2026, 5, 10, 12));
        $data = $this->createUserWithPermission([
            'invoice-settings:view',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-settings.show', [$data->organization->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.organization_id', $data->organization->getKey());
        $response->assertJsonPath('data.seller_name', null);
        $response->assertJsonPath('data.e_invoicing_enabled', false);
        $response->assertJsonPath('data.logo_url', null);
        $response->assertJsonPath('data.reference_format', '{YYYY}-{SEQ:4}');
        $response->assertJsonPath('data.next_reference', '2026-0001');
        $this->assertDatabaseCount(InvoiceSetting::class, 1);
    }

    public function test_show_endpoint_returns_existing_settings(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-settings:view',
        ]);
        $settings = InvoiceSetting::factory()->forOrganization($data->organization)->create([
            'seller_name' => 'ACME GmbH',
            'tax_rate_default' => 2000,
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.invoice-settings.show', [$data->organization->getKey()]));

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.seller_name', 'ACME GmbH');
        $response->assertJsonPath('data.tax_rate_default', 2000);
        $this->assertDatabaseCount(InvoiceSetting::class, 1);
    }

    public function test_update_endpoint_fails_if_user_has_no_permission_to_update_invoice_settings(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-settings:view',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'seller_name' => 'ACME GmbH',
        ]);

        // Assert
        $response->assertForbidden();
    }

    public function test_update_endpoint_fails_if_input_is_invalid(): void
    {
        // Arrange
        $data = $this->createUserWithPermission([
            'invoice-settings:update',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'seller_address_country' => 'XX',
            'seller_email' => 'not-an-email',
            'tax_rate_default' => -1,
            'logo' => 'not-an-image',
            'reference_format' => 'INV-{SEQ:4}',
        ]);

        // Assert
        $this->assertResponseCode($response, 422);
        $response->assertJsonValidationErrors(['seller_address_country', 'seller_email', 'tax_rate_default', 'logo', 'reference_format']);
    }

    public function test_update_endpoint_updates_settings_and_stores_logo(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-settings:update',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'seller_name' => 'ACME GmbH',
            'seller_vatin' => 'ATU12345678',
            'seller_address_line_1' => 'Main Street 1',
            'seller_address_post_code' => '1010',
            'seller_address_city' => 'Vienna',
            'seller_address_country' => 'AT',
            'seller_email' => 'billing@acme.test',
            'footer_default' => 'Thank you!',
            'notes_default' => 'Notes',
            'tax_rate_default' => 2000,
            'e_invoicing_enabled' => true,
            'payment_iban_default' => 'AT611904300234573201',
            'payment_terms_default' => 'Payable within 14 days.',
            'due_days_default' => 14,
            'reference_format' => 'RE-{YYYY}-{SEQ:5}',
            'logo' => 'data:image/png;base64,'.self::PNG_BASE64,
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.seller_name', 'ACME GmbH');
        $response->assertJsonPath('data.seller_address_country', 'AT');
        $response->assertJsonPath('data.tax_rate_default', 2000);
        $response->assertJsonPath('data.e_invoicing_enabled', true);
        $response->assertJsonPath('data.due_days_default', 14);
        $response->assertJsonPath('data.reference_format', 'RE-{YYYY}-{SEQ:5}');
        $response->assertJsonPath('data.next_reference', 'RE-'.Carbon::now()->year.'-00001');
        $settings = InvoiceSetting::query()->whereBelongsTo($data->organization, 'organization')->firstOrFail();
        $this->assertNotNull($settings->logo_path);
        Storage::disk(config('filesystems.public'))->assertExists($settings->logo_path);
        $this->assertNotNull($response->json('data.logo_url'));
    }

    public function test_update_endpoint_removes_logo_if_null_is_sent_and_keeps_omitted_fields(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $data = $this->createUserWithPermission([
            'invoice-settings:update',
        ]);
        Storage::disk(config('filesystems.public'))->put('invoice-logos/old.png', 'png');
        InvoiceSetting::factory()->forOrganization($data->organization)->create([
            'seller_name' => 'ACME GmbH',
            'logo_path' => 'invoice-logos/old.png',
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.invoice-settings.update', [$data->organization->getKey()]), [
            'logo' => null,
        ]);

        // Assert
        $this->assertResponseCode($response, 200);
        $response->assertJsonPath('data.logo_url', null);
        $response->assertJsonPath('data.seller_name', 'ACME GmbH');
        Storage::disk(config('filesystems.public'))->assertMissing('invoice-logos/old.png');
    }
}
