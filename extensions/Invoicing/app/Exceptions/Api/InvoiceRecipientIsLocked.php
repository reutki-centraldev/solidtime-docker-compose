<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class InvoiceRecipientIsLocked extends InvoicingApiException
{
    public const string KEY = 'invoice_recipient_is_locked';
}
