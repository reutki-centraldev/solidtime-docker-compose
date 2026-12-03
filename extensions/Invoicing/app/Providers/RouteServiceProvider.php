<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define the routes for the application.
     */
    public function map(): void
    {
        Route::middleware('api')
            ->prefix('api')
            ->name('api.')
            ->group(dirname(__DIR__, 2).'/routes/api.php');

        Route::middleware('web')
            ->group(dirname(__DIR__, 2).'/routes/web.php');
    }
}
