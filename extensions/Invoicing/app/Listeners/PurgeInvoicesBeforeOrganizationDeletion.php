<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Listeners;

use App\Events\BeforeOrganizationDeletion;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes all invoicing data of an organization before the core deletes the organization.
 * Must run before the time entries are deleted, since the time entry links restrict their deletion.
 */
class PurgeInvoicesBeforeOrganizationDeletion
{
    public function __construct(
        private readonly InvoiceLogoStorage $logoStorage,
    ) {}

    public function handle(BeforeOrganizationDeletion $event): void
    {
        $organization = $event->organization;
        $invoiceIds = Invoice::query()->whereBelongsTo($organization, 'organization')->select('id');

        $logoPaths = Invoice::query()
            ->whereBelongsTo($organization, 'organization')
            ->whereNotNull('seller_logo_path')
            ->pluck('seller_logo_path')
            ->merge(InvoiceSetting::query()->whereBelongsTo($organization, 'organization')->whereNotNull('logo_path')->pluck('logo_path'))
            ->all();
        $pdfPaths = Invoice::query()
            ->whereBelongsTo($organization, 'organization')
            ->whereNotNull('pdf_path')
            ->pluck('pdf_path')
            ->all();

        InvoiceEntryTimeEntry::query()->whereIn('invoice_id', $invoiceIds)->delete();
        InvoiceEntry::query()->whereIn('invoice_id', $invoiceIds)->delete();
        Invoice::query()->whereBelongsTo($organization, 'organization')->delete();
        InvoiceRecipient::query()->whereBelongsTo($organization, 'organization')->delete();
        InvoiceSetting::query()->whereBelongsTo($organization, 'organization')->delete();
        InvoiceReferenceCounter::query()->whereBelongsTo($organization, 'organization')->delete();

        // Note: Deleting files can not be rolled back, therefore it is done after the transaction was committed
        $organizationId = $organization->getKey();
        DB::afterCommit(function () use ($logoPaths, $pdfPaths, $organizationId): void {
            $publicDisk = $this->logoStorage->disk();
            foreach ($logoPaths as $path) {
                $publicDisk->delete($path);
            }
            $publicDisk->deleteDirectory($this->logoStorage->folder($organizationId));

            $privateDisk = Storage::disk((string) config('filesystems.private'));
            foreach ($pdfPaths as $path) {
                $privateDisk->delete($path);
            }
            $privateDisk->deleteDirectory('invoices/'.$organizationId);
        });
    }
}
