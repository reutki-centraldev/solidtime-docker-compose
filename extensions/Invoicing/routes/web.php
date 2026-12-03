<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware([
    'auth:web',
    'auth.session',
    'verified',
])->group(function (): void {
    Route::get('/invoices', function () {
        return Inertia::render('Invoicing::Invoices');
    })->name('invoices');
});
