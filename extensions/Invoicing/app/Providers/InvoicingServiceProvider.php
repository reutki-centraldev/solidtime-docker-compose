<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Providers;

use App\Models\TimeEntry;
use Extensions\Invoicing\App\Exceptions\Api\TimeEntryIsInvoiced;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Observers\InvoicedTimeEntryObserver;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use Symfony\Component\HttpFoundation\Response;

class InvoicingServiceProvider extends ServiceProvider
{
    protected string $name = 'Invoicing';

    protected string $nameLower = 'invoicing';

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->mergeConfigFrom($this->modulePath('config/config.php'), $this->nameLower);
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        // Resolve Inertia pages "Invoicing::<Page>" to resources/js/Pages/<Page>.vue (used to check that pages exist)
        $this->app->extend('inertia.view-finder', function (FileViewFinder $finder): FileViewFinder {
            $finder->addNamespace($this->name, $this->modulePath('resources/js/Pages'));

            return $finder;
        });
    }

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom($this->modulePath('database/migrations'));
        $this->loadViewsFrom($this->modulePath('resources/views'), $this->nameLower);
        $this->loadTranslationsFrom($this->modulePath('lang'), $this->nameLower);

        Relation::morphMap([
            'invoice' => Invoice::class,
            'invoice-entry' => InvoiceEntry::class,
            'invoice-entry-time-entry' => InvoiceEntryTimeEntry::class,
            'invoice-recipient' => InvoiceRecipient::class,
            'invoice-reference-counter' => InvoiceReferenceCounter::class,
            'invoice-setting' => InvoiceSetting::class,
        ]);

        TimeEntry::observe(InvoicedTimeEntryObserver::class);

        $this->registerExceptionRendering();
    }

    /**
     * Core bulk deletions of time entries (for example removing a member with all its time entries) are not observable.
     * They are blocked by the foreign key of the time entry links; this renders that case as a proper API error instead of a 500.
     */
    private function registerExceptionRendering(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if (! $handler instanceof Handler) {
                return;
            }
            $handler->renderable(function (QueryException $exception, Request $request): ?Response {
                if ($exception->getCode() !== '23503'
                    || ! str_contains($exception->getMessage(), 'invoice_entry_time_entries_time_entry_id_foreign')) {
                    return null;
                }

                return (new TimeEntryIsInvoiced)->render($request);
            });
        });
    }

    private function modulePath(string $path): string
    {
        return dirname(__DIR__, 2).'/'.$path;
    }
}
