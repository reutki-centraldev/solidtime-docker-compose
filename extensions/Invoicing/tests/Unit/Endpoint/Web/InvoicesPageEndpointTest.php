<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Web;

use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\Endpoint\Web\EndpointTestAbstract;

class InvoicesPageEndpointTest extends EndpointTestAbstract
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'invoices' => ['/invoices', 'Invoicing::Invoices'],
            'recipients' => ['/invoices/recipients', 'Invoicing::Recipients'],
            'settings' => ['/invoices/settings', 'Invoicing::Settings'],
            'create' => ['/invoices/create', 'Invoicing::InvoiceEdit'],
        ];
    }

    #[DataProvider('pages')]
    public function test_invoicing_page_renders_the_module_page(string $url, string $component): void
    {
        // Arrange
        $this->withoutVite();
        $user = User::factory()->withPersonalOrganization()->create();
        $this->actingAs($user);

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where('has_invoicing_extension', true)
        );
    }

    public function test_create_page_has_no_invoice_id(): void
    {
        // Arrange
        $this->withoutVite();
        $user = User::factory()->withPersonalOrganization()->create();
        $this->actingAs($user);

        // Act
        $response = $this->get('/invoices/create');

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Invoicing::InvoiceEdit')
            ->where('invoiceId', null)
        );
    }

    public function test_edit_page_passes_the_invoice_id(): void
    {
        // Arrange
        $this->withoutVite();
        $user = User::factory()->withPersonalOrganization()->create();
        $this->actingAs($user);
        $invoiceId = (string) Str::uuid();

        // Act
        $response = $this->get('/invoices/'.$invoiceId);

        // Assert
        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Invoicing::InvoiceEdit')
            ->where('invoiceId', $invoiceId)
        );
    }

    public function test_edit_page_requires_a_uuid(): void
    {
        // Arrange
        $user = User::factory()->withPersonalOrganization()->create();
        $this->actingAs($user);

        // Act
        $response = $this->get('/invoices/not-a-uuid');

        // Assert
        $response->assertNotFound();
    }

    public function test_invoices_page_requires_authentication(): void
    {
        // Act
        $response = $this->get('/invoices');

        // Assert
        $response->assertRedirect();
    }
}
