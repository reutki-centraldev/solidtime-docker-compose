<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class InvoiceCanNotBeDeleted extends InvoicingApiException
{
    public const string KEY = 'invoice_can_not_be_deleted';
}
