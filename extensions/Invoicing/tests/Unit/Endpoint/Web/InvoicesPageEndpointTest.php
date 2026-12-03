<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Endpoint\Web;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Unit\Endpoint\Web\EndpointTestAbstract;

class InvoicesPageEndpointTest extends EndpointTestAbstract
{
    public function test_invoices_page_renders_the_invoicing_placeholder_page(): void
    {
        // Arrange
        $this->withoutVite();
        $user = User::factory()->withPersonalOrganization()->create();
        $this->actingAs($user);

        // Act
        $response = $this->get('/invoices');

        // Assert
        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Invoicing::Invoices')
            ->where('has_invoicing_extension', true)
        );
    }

    public function test_invoices_page_requires_authentication(): void
    {
        // Act
        $response = $this->get('/invoices');

        // Assert
        $response->assertRedirect();
    }
}
