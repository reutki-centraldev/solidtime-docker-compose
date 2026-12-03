<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\Organization;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceRecipientIsLocked;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceRecipientStillInUseApiException;
use Extensions\Invoicing\App\Http\Requests\V1\InvoiceRecipient\InvoiceRecipientIndexRequest;
use Extensions\Invoicing\App\Http\Requests\V1\InvoiceRecipient\InvoiceRecipientRequest;
use Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient\InvoiceRecipientCollection;
use Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient\InvoiceRecipientResource;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class InvoiceRecipientController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?InvoiceRecipient $invoiceRecipient = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($invoiceRecipient !== null && $invoiceRecipient->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Invoice recipient does not belong to organization');
        }
    }

    /**
     * Get invoice recipients
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoiceRecipients
     */
    public function index(Organization $organization, InvoiceRecipientIndexRequest $request): InvoiceRecipientCollection
    {
        $this->checkPermission($organization, 'invoice-recipients:view');

        $query = InvoiceRecipient::query()
            ->whereBelongsTo($organization, 'organization')
            ->withResourceAggregates()
            ->orderBy('created_at', 'desc')
            ->orderBy('id');

        $filterArchived = $request->getFilterArchived();
        if ($filterArchived === 'true') {
            $query->whereNotNull('archived_at');
        } elseif ($filterArchived === 'false') {
            $query->whereNull('archived_at');
        }

        $clientId = $request->getFilterClientId();
        if ($clientId !== null) {
            $query->where('client_id', '=', $clientId);
        }

        $recipients = $query->paginate(config('app.pagination_per_page_default'));

        return new InvoiceRecipientCollection($recipients);
    }

    /**
     * Get invoice recipient
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoiceRecipient
     */
    public function show(Organization $organization, InvoiceRecipient $invoiceRecipient): InvoiceRecipientResource
    {
        $this->checkPermission($organization, 'invoice-recipients:view', $invoiceRecipient);

        return new InvoiceRecipientResource($invoiceRecipient->loadResourceAggregates());
    }

    /**
     * Create invoice recipient
     *
     * @throws AuthorizationException
     *
     * @operationId createInvoiceRecipient
     */
    public function store(Organization $organization, InvoiceRecipientRequest $request): InvoiceRecipientResource
    {
        $this->checkPermission($organization, 'invoice-recipients:create');

        $recipient = new InvoiceRecipient;
        $recipient->organization()->associate($organization);
        $this->fill($recipient, $request);
        $this->saveWithLogo($recipient, $request, null);
        $recipient->refresh();

        // Note: The response has the status code 201, since the model was recently created
        return new InvoiceRecipientResource($recipient->loadResourceAggregates());
    }

    /**
     * Update invoice recipient
     *
     * Recipients that are used by an invoice that is not a draft anymore are locked, only `is_archived` (and `client_id`) can be changed.
     *
     * @throws AuthorizationException|InvoiceRecipientIsLocked
     *
     * @operationId updateInvoiceRecipient
     */
    public function update(Organization $organization, InvoiceRecipient $invoiceRecipient, InvoiceRecipientRequest $request): InvoiceRecipientResource
    {
        $this->checkPermission($organization, 'invoice-recipients:update', $invoiceRecipient);

        if ($this->changesContent($invoiceRecipient, $request) && $invoiceRecipient->hasNonDraftInvoices()) {
            throw new InvoiceRecipientIsLocked;
        }

        $this->fill($invoiceRecipient, $request);
        $this->saveWithLogo($invoiceRecipient, $request, $invoiceRecipient->logo_path);

        return new InvoiceRecipientResource($invoiceRecipient->loadResourceAggregates());
    }

    /**
     * Duplicate invoice recipient
     *
     * Creates a new recipient from the given data; fields that are omitted are copied from the duplicated recipient.
     *
     * @throws AuthorizationException
     *
     * @operationId duplicateInvoiceRecipient
     */
    public function duplicate(Organization $organization, InvoiceRecipient $invoiceRecipient, InvoiceRecipientRequest $request): InvoiceRecipientResource
    {
        $this->checkPermission($organization, 'invoice-recipients:create', $invoiceRecipient);

        $recipient = $invoiceRecipient->replicate(['id', 'archived_at', 'created_at', 'updated_at']);
        $recipient->archived_at = null;
        // Note: The copy gets its own logo file, so deleting one of the recipients does not remove the logo of the other
        $recipient->logo_path = $request->has('logo') ? null : $this->logoStorage()->copy($organization->getKey(), $invoiceRecipient->logo_path);
        $this->fill($recipient, $request);
        $this->saveWithLogo($recipient, $request, null);

        // Note: The response has the status code 201, since the model was recently created
        return new InvoiceRecipientResource($recipient->loadResourceAggregates());
    }

    /**
     * Delete invoice recipient
     *
     * @throws AuthorizationException|InvoiceRecipientStillInUseApiException
     *
     * @operationId deleteInvoiceRecipient
     */
    public function destroy(Organization $organization, InvoiceRecipient $invoiceRecipient): JsonResponse
    {
        $this->checkPermission($organization, 'invoice-recipients:delete', $invoiceRecipient);

        if ($invoiceRecipient->invoices()->exists()) {
            throw new InvoiceRecipientStillInUseApiException;
        }

        $logoPath = $invoiceRecipient->logo_path;
        $invoiceRecipient->delete();
        $this->logoStorage()->delete($logoPath);

        return response()->json(null, 204);
    }

    private function fill(InvoiceRecipient $recipient, InvoiceRecipientRequest $request): void
    {
        foreach (InvoiceRecipient::CONTENT_FIELDS as $field) {
            if ($request->has($field)) {
                $recipient->{$field} = $request->input($field);
            }
        }
        if ($request->has('client_id')) {
            $recipient->client_id = $request->input('client_id');
        }
        foreach (InvoiceRecipient::TEMPLATE_FIELDS as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                $recipient->{$field} = $value === '' ? null : $value;
            }
        }
        if ($request->has('is_archived')) {
            $recipient->archived_at = $request->getIsArchived() ? ($recipient->archived_at ?? Carbon::now()) : null;
        }
    }

    /**
     * Saves the recipient and replaces its template logo if the request contains `logo`.
     * The previous logo file is removed after a successful save, a new logo file is removed if the save fails.
     */
    private function saveWithLogo(InvoiceRecipient $recipient, InvoiceRecipientRequest $request, ?string $previousLogoPath): void
    {
        $storage = $this->logoStorage();
        $newLogoPath = null;
        if ($request->has('logo')) {
            /** @var string|null $logo */
            $logo = $request->input('logo');
            $newLogoPath = $logo === null ? null : $storage->storeBase64($recipient->organization_id, $logo);
            $recipient->logo_path = $newLogoPath;
        }

        try {
            DB::transaction(fn () => $recipient->save());
        } catch (Throwable $exception) {
            $storage->delete($newLogoPath);
            throw $exception;
        }

        if ($request->has('logo') && $previousLogoPath !== null && $previousLogoPath !== $recipient->logo_path) {
            $storage->delete($previousLogoPath);
        }
    }

    private function logoStorage(): InvoiceLogoStorage
    {
        return app(InvoiceLogoStorage::class);
    }

    private function changesContent(InvoiceRecipient $recipient, InvoiceRecipientRequest $request): bool
    {
        foreach (InvoiceRecipient::CONTENT_FIELDS as $field) {
            if ($request->has($field) && $request->input($field) !== $recipient->getAttribute($field)) {
                return true;
            }
        }

        return false;
    }
}
