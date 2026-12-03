<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class InvoiceStatusTransitionNotAllowed extends InvoicingApiException
{
    public const string KEY = 'invoice_status_transition_not_allowed';
}
