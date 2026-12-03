<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit;

use App\Models\Member;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Unit\Endpoint\Api\V1\ApiEndpointTestAbstract;

abstract class InvoicingTestCase extends ApiEndpointTestAbstract
{
    /**
     * A tiny valid PNG image (1x1 pixel) as base64.
     */
    protected const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function createRecipient(Organization $organization, array $attributes = []): InvoiceRecipient
    {
        return InvoiceRecipient::factory()->forOrganization($organization)->create($attributes);
    }

    /**
     * @param  array<int, array{unit_price: int, quantity: string|int|float}>  $entries
     */
    protected function createInvoice(Organization $organization, array $attributes = [], array $entries = []): Invoice
    {
        $invoice = Invoice::factory()->forOrganization($organization)->create($attributes);
        foreach ($entries as $index => $entry) {
            InvoiceEntry::factory()->forInvoice($invoice)->create(array_merge([
                'order_index' => $index,
            ], $entry));
        }

        return $invoice;
    }

    protected function createBillableTimeEntry(Member $member, Carbon $start, int $seconds, ?int $rate = 10000, ?Project $project = null, array $attributes = []): TimeEntry
    {
        return TimeEntry::factory()
            ->forMember($member)
            ->forProject($project)
            ->startWithDuration($start, $seconds)
            ->create(array_merge([
                'billable' => true,
                'billable_rate' => $rate,
            ], $attributes));
    }

    /**
     * Links the time entries to a (new) entry of the invoice.
     *
     * @param  array<TimeEntry>  $timeEntries
     */
    protected function linkTimeEntries(Invoice $invoice, array $timeEntries): InvoiceEntry
    {
        $entry = InvoiceEntry::factory()->forInvoice($invoice)->create();
        foreach ($timeEntries as $timeEntry) {
            InvoiceEntryTimeEntry::query()->create([
                'id' => (string) Str::uuid(),
                'invoice_entry_id' => $entry->getKey(),
                'invoice_id' => $invoice->getKey(),
                'time_entry_id' => $timeEntry->getKey(),
                'seconds' => 3600,
                'billable_rate' => $timeEntry->billable_rate,
            ]);
        }

        return $entry;
    }

    /**
     * Configures Gotenberg and returns an HTTP client that answers every request with a fake PDF.
     *
     * @param  array<int, array<string, mixed>>  $history  Filled with the sent requests
     */
    protected function fakeGotenbergClient(array &$history = []): Client
    {
        config(['services.gotenberg.url' => 'http://gotenberg.test']);
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4 fake pdf'),
            new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4 fake pdf 2'),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new Client(['handler' => $stack]);
    }
}
