<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Controllers\Api\V1;

use App\Exceptions\Api\PdfRendererIsNotConfiguredException;
use App\Http\Controllers\Api\V1\Controller;
use App\Models\Organization;
use Extensions\Invoicing\App\Exceptions\Api\EInvoicingNotAvailable;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceCanNotBeDeleted;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceIsNotEditable;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceStatusTransitionNotAllowed;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceBillableTimeRequest;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceCopyRequest;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceDownloadRequest;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceIndexRequest;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceStoreRequest;
use Extensions\Invoicing\App\Http\Requests\V1\Invoice\InvoiceUpdateRequest;
use Extensions\Invoicing\App\Http\Resources\V1\Invoice\DetailedInvoiceResource;
use Extensions\Invoicing\App\Http\Resources\V1\Invoice\InvoiceBillableTimeResource;
use Extensions\Invoicing\App\Http\Resources\V1\Invoice\InvoiceCollection;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Service\InvoicePdfRenderer;
use Extensions\Invoicing\App\Service\InvoiceService;
use Extensions\Invoicing\App\Service\InvoiceTimeEntryBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?Invoice $invoice = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($invoice !== null && $invoice->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Invoice does not belong to organization');
        }
    }

    /**
     * Get invoices
     *
     * Ordered by invoice date (newest first).
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoices
     */
    public function index(Organization $organization, InvoiceIndexRequest $request): InvoiceCollection
    {
        $this->checkPermission($organization, 'invoices:view');

        $query = Invoice::query()
            ->whereBelongsTo($organization, 'organization')
            ->with(['recipient'])
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->orderBy('id');

        $status = $request->getStatus();
        if ($status !== null) {
            $query->where('status', '=', $status->value);
        }
        if ($request->has('invoice_recipient_id')) {
            $query->where('invoice_recipient_id', '=', $request->input('invoice_recipient_id'));
        }
        if ($request->has('date_from')) {
            $query->where('date', '>=', $request->input('date_from'));
        }
        if ($request->has('date_to')) {
            $query->where('date', '<=', $request->input('date_to'));
        }

        $invoices = $query->paginate(config('app.pagination_per_page_default'));

        return new InvoiceCollection($invoices);
    }

    /**
     * Create invoice
     *
     * Creates a draft. Money is in cents, `tax_rate` and percentage discounts in hundredths of a percent (2000 = 20.00%).
     * Lines can be created from tracked time either with `entries[].time_entry_ids` (see `GET /invoices/billable-time`)
     * or with `time_entries` (the server builds the lines); linked time entries are locked.
     *
     * @throws AuthorizationException
     *
     * @operationId createInvoice
     */
    public function store(Organization $organization, InvoiceStoreRequest $request, InvoiceService $invoiceService): DetailedInvoiceResource
    {
        $this->checkPermission($organization, 'invoices:create');
        if ($request->usesTimeEntries()) {
            $this->checkPermission($organization, 'time-entries:view:all');
        }

        $invoice = $invoiceService->create($organization, $request->validated(), $this->user()->timezone);

        // Note: The response has the status code 201, since the model was recently created
        return new DetailedInvoiceResource($invoiceService->loadDetails($invoice));
    }

    /**
     * Get billable time for an invoice
     *
     * Suggests invoice entries from stopped, billable work time entries in the period that are not invoiced yet.
     * The entries are grouped (`group`, default: project) and split by billable rate, `quantity` is in hours.
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoiceBillableTime
     */
    public function billableTime(Organization $organization, InvoiceBillableTimeRequest $request, InvoiceTimeEntryBuilder $builder): InvoiceBillableTimeResource
    {
        $this->checkPermission($organization, 'invoices:create');
        $this->checkPermission($organization, 'time-entries:view:all');

        $result = $builder->build($organization, $request->getFilter($this->user()->timezone));

        return new InvoiceBillableTimeResource($result);
    }

    /**
     * Get invoice
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoice
     */
    public function show(Organization $organization, Invoice $invoice, InvoiceService $invoiceService): DetailedInvoiceResource
    {
        $this->checkPermission($organization, 'invoices:view', $invoice);

        return new DetailedInvoiceResource($invoiceService->loadDetails($invoice));
    }

    /**
     * Update invoice
     *
     * @throws AuthorizationException|InvoiceIsNotEditable|InvoiceStatusTransitionNotAllowed
     *
     * @operationId updateInvoice
     */
    public function update(Organization $organization, Invoice $invoice, InvoiceUpdateRequest $request, InvoiceService $invoiceService): DetailedInvoiceResource
    {
        $this->checkPermission($organization, 'invoices:update', $invoice);
        if ($request->usesTimeEntries()) {
            $this->checkPermission($organization, 'time-entries:view:all');
        }

        $invoice = $invoiceService->update($invoice, $request->validated(), $this->user()->timezone);

        return new DetailedInvoiceResource($invoiceService->loadDetails($invoice));
    }

    /**
     * Delete invoice
     *
     * Only drafts can be deleted, the time entries of the invoice are freed.
     *
     * @throws AuthorizationException|InvoiceCanNotBeDeleted
     *
     * @operationId deleteInvoice
     */
    public function destroy(Organization $organization, Invoice $invoice, InvoiceService $invoiceService): JsonResponse
    {
        $this->checkPermission($organization, 'invoices:delete', $invoice);

        $invoiceService->delete($invoice);

        return response()->json(null, 204);
    }

    /**
     * Copy invoice
     *
     * Creates a new draft dated today with the same content, without time entry links.
     *
     * @throws AuthorizationException
     *
     * @operationId copyInvoice
     */
    public function copy(Organization $organization, Invoice $invoice, InvoiceCopyRequest $request, InvoiceService $invoiceService): DetailedInvoiceResource
    {
        $this->checkPermission($organization, 'invoices:create', $invoice);

        $copy = $invoiceService->copy($invoice, $request->getReference());

        // Note: The response has the status code 201, since the model was recently created
        return new DetailedInvoiceResource($invoiceService->loadDetails($copy));
    }

    /**
     * Download invoice
     *
     * Renders the invoice as PDF and returns a temporary download link (valid for 5 minutes).
     *
     * @throws AuthorizationException|PdfRendererIsNotConfiguredException|EInvoicingNotAvailable
     *
     * @operationId downloadInvoice
     */
    public function download(Organization $organization, Invoice $invoice, InvoiceDownloadRequest $request, InvoicePdfRenderer $renderer): JsonResponse
    {
        $this->checkPermission($organization, 'invoices:download', $invoice);

        if ($request->getWithEInvoice()) {
            throw new EInvoicingNotAvailable;
        }

        $path = $renderer->render($invoice);

        return response()->json([
            /** @var string Temporary download link of the PDF */
            'download_link' => $renderer->temporaryUrl($invoice, $path),
        ]);
    }

    /**
     * Download e-invoice
     *
     * E-invoicing is not available yet.
     *
     * @throws AuthorizationException|EInvoicingNotAvailable
     *
     * @operationId downloadEInvoice
     */
    public function downloadEInvoice(Organization $organization, Invoice $invoice): JsonResponse
    {
        $this->checkPermission($organization, 'invoices:download', $invoice);

        throw new EInvoicingNotAvailable;
    }
}
