<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware([
    'auth:web',
    'auth.session',
    'verified',
])->group(function (): void {
    // Note: The pages load their data through the API, which also checks the permissions
    Route::get('/invoices', function () {
        return Inertia::render('Invoicing::Invoices');
    })->name('invoices');

    Route::get('/invoices/create', function () {
        return Inertia::render('Invoicing::InvoiceEdit', [
            'invoiceId' => null,
        ]);
    })->name('invoices.create');

    Route::get('/invoices/recipients', function () {
        return Inertia::render('Invoicing::Recipients');
    })->name('invoices.recipients');

    Route::get('/invoices/settings', function () {
        return Inertia::render('Invoicing::Settings');
    })->name('invoices.settings');

    Route::get('/invoices/{invoice}', function (string $invoice) {
        return Inertia::render('Invoicing::InvoiceEdit', [
            'invoiceId' => $invoice,
        ]);
    })->whereUuid('invoice')->name('invoices.edit');
});
