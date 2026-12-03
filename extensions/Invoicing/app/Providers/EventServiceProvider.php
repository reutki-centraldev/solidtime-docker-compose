<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Providers;

use App\Events\BeforeOrganizationDeletion;
use Extensions\Invoicing\App\Listeners\PurgeInvoicesBeforeOrganizationDeletion;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        BeforeOrganizationDeletion::class => [
            PurgeInvoicesBeforeOrganizationDeletion::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
