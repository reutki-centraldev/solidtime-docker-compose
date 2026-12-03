<?php

declare(strict_types=1);

use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceController;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceRecipientController;
use Extensions\Invoicing\App\Http\Controllers\Api\V1\InvoiceSettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(static function (): void {
    Route::middleware([
        'auth:api',
        'verified',
        'check-organization-member',
    ])->group(static function (): void {
        // Invoice setting routes
        Route::name('invoice-settings.')->prefix('/organizations/{organization}')->group(static function (): void {
            Route::get('/invoice-settings', [InvoiceSettingController::class, 'show'])->name('show');
            Route::put('/invoice-settings', [InvoiceSettingController::class, 'update'])->name('update')->middleware('check-organization-blocked');
        });

        // Invoice recipient routes
        Route::name('invoice-recipients.')->prefix('/organizations/{organization}')->group(static function (): void {
            Route::get('/invoice-recipients', [InvoiceRecipientController::class, 'index'])->name('index');
            Route::post('/invoice-recipients', [InvoiceRecipientController::class, 'store'])->name('store')->middleware('check-organization-blocked');
            Route::get('/invoice-recipients/{invoiceRecipient}', [InvoiceRecipientController::class, 'show'])->name('show');
            Route::put('/invoice-recipients/{invoiceRecipient}', [InvoiceRecipientController::class, 'update'])->name('update')->middleware('check-organization-blocked');
            Route::post('/invoice-recipients/{invoiceRecipient}/duplicate', [InvoiceRecipientController::class, 'duplicate'])->name('duplicate')->middleware('check-organization-blocked');
            Route::delete('/invoice-recipients/{invoiceRecipient}', [InvoiceRecipientController::class, 'destroy'])->name('destroy');
        });

        // Invoice routes
        Route::name('invoices.')->prefix('/organizations/{organization}')->group(static function (): void {
            Route::get('/invoices', [InvoiceController::class, 'index'])->name('index');
            Route::post('/invoices', [InvoiceController::class, 'store'])->name('store')->middleware('check-organization-blocked');
            // Note: Has to be registered before the {invoice} routes
            Route::get('/invoices/billable-time', [InvoiceController::class, 'billableTime'])->name('billable-time');
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('show');
            Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('update')->middleware('check-organization-blocked');
            Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('destroy');
            Route::post('/invoices/{invoice}/copy', [InvoiceController::class, 'copy'])->name('copy')->middleware('check-organization-blocked');
            Route::post('/invoices/{invoice}/download', [InvoiceController::class, 'download'])->name('download');
            Route::post('/invoices/{invoice}/download-e-invoice', [InvoiceController::class, 'downloadEInvoice'])->name('download-e-invoice');
        });
    });
});
