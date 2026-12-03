<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class TimeEntryIsInvoiced extends InvoicingApiException
{
    public const string KEY = 'time_entry_is_invoiced';
}
