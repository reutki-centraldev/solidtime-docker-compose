<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Listeners;

use App\Enums\Role;
use App\Models\Organization;
use App\Service\DeletionService;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Listeners\PurgeInvoicesBeforeOrganizationDeletion;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PurgeInvoicesBeforeOrganizationDeletion::class)]
class PurgeInvoicesBeforeOrganizationDeletionTest extends InvoicingTestCase
{
    public function test_deleting_an_organization_deletes_all_invoicing_data_and_files(): void
    {
        // Arrange
        $this->mockPublicStorage();
        $this->mockPrivateStorage();
        $data = $this->createUserWithRole(Role::Owner);
        $organization = $data->organization;
        Storage::disk(config('filesystems.public'))->put('invoice-logos/'.$organization->getKey().'/logo.png', 'png');
        Storage::disk(config('filesystems.private'))->put('invoices/'.$organization->getKey().'/invoice.pdf', 'pdf');
        InvoiceSetting::factory()->forOrganization($organization)->create(['logo_path' => 'invoice-logos/'.$organization->getKey().'/logo.png']);
        $invoice = $this->createInvoice($organization, [
            'status' => InvoiceStatus::Sent,
            'pdf_path' => 'invoices/'.$organization->getKey().'/invoice.pdf',
        ], [['unit_price' => 100, 'quantity' => '1']]);
        $timeEntry = $this->createBillableTimeEntry($data->member, Carbon::create(2026, 11, 2, 9), 3600);
        $this->linkTimeEntries($invoice, [$timeEntry]);
        InvoiceReferenceCounter::query()->create(['organization_id' => $organization->getKey(), 'year' => 2026, 'last_number' => 3]);
        $otherInvoice = Invoice::factory()->create();

        // Act
        app(DeletionService::class)->deleteOrganization($organization);

        // Assert
        $this->assertDatabaseMissing(Organization::class, ['id' => $organization->getKey()]);
        $this->assertSame(0, Invoice::query()->where('organization_id', $organization->getKey())->count());
        $this->assertSame(0, InvoiceEntry::query()->where('invoice_id', $invoice->getKey())->count());
        $this->assertSame(0, InvoiceEntryTimeEntry::query()->count());
        $this->assertSame(0, InvoiceRecipient::query()->where('organization_id', $organization->getKey())->count());
        $this->assertSame(0, InvoiceSetting::query()->where('organization_id', $organization->getKey())->count());
        $this->assertSame(0, InvoiceReferenceCounter::query()->where('organization_id', $organization->getKey())->count());
        $this->assertDatabaseHas(Invoice::class, ['id' => $otherInvoice->getKey()]);
        Storage::disk(config('filesystems.public'))->assertMissing('invoice-logos/'.$organization->getKey().'/logo.png');
        Storage::disk(config('filesystems.private'))->assertMissing('invoices/'.$organization->getKey().'/invoice.pdf');
    }
}
