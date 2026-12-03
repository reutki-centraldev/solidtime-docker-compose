<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class EInvoicingNotAvailable extends InvoicingApiException
{
    public const string KEY = 'e_invoicing_not_available';
}
