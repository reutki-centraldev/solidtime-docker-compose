<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\Organization;
use Extensions\Invoicing\App\Http\Requests\V1\InvoiceSetting\InvoiceSettingUpdateRequest;
use Extensions\Invoicing\App\Http\Resources\V1\InvoiceSetting\InvoiceSettingResource;
use Extensions\Invoicing\App\Service\InvoiceLogoStorage;
use Extensions\Invoicing\App\Service\InvoiceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class InvoiceSettingController extends Controller
{
    /**
     * Get invoice settings
     *
     * The settings are created with empty values on first access.
     *
     * @throws AuthorizationException
     *
     * @operationId getInvoiceSettings
     */
    public function show(Organization $organization, InvoiceService $invoiceService): InvoiceSettingResource
    {
        $this->checkPermission($organization, 'invoice-settings:view');

        $settings = $invoiceService->getSettings($organization);

        return new InvoiceSettingResource($settings);
    }

    /**
     * Update invoice settings
     *
     * @throws AuthorizationException
     *
     * @operationId updateInvoiceSettings
     */
    public function update(Organization $organization, InvoiceSettingUpdateRequest $request, InvoiceService $invoiceService, InvoiceLogoStorage $logoStorage): InvoiceSettingResource
    {
        $this->checkPermission($organization, 'invoice-settings:update');

        $settings = $invoiceService->getSettings($organization);
        $fields = [
            'seller_name',
            'seller_vatin',
            'seller_address_line_1',
            'seller_address_line_2',
            'seller_address_line_3',
            'seller_address_post_code',
            'seller_address_city',
            'seller_address_country',
            'seller_phone',
            'seller_email',
            'footer_default',
            'notes_default',
            'tax_rate_default',
            'e_invoicing_enabled',
            'payment_iban_default',
            'payment_terms_default',
            'due_days_default',
            'reference_format',
            'layout_default',
        ];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $settings->{$field} = $request->input($field);
            }
        }

        $previousLogoPath = $settings->logo_path;
        if ($request->has('logo')) {
            /** @var string|null $logo */
            $logo = $request->input('logo');
            $settings->logo_path = $logo === null ? null : $logoStorage->storeBase64($organization->getKey(), $logo);
        }

        DB::transaction(fn () => $settings->save());

        if ($previousLogoPath !== null && $previousLogoPath !== $settings->logo_path) {
            $logoStorage->delete($previousLogoPath);
        }

        return new InvoiceSettingResource($settings);
    }
}
