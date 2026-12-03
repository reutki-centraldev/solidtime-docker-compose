<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

class InvoiceIsNotEditable extends InvoicingApiException
{
    public const string KEY = 'invoice_is_not_editable';
}
