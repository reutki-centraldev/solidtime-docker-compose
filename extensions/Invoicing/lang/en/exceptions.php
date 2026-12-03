<?php

declare(strict_types=1);

use Extensions\Invoicing\App\Exceptions\Api\EInvoicingNotAvailable;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceCanNotBeDeleted;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceIsNotEditable;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceRecipientIsLocked;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceStatusTransitionNotAllowed;
use Extensions\Invoicing\App\Exceptions\Api\TimeEntryIsInvoiced;

return [
    'api' => [
        InvoiceIsNotEditable::KEY => 'The invoice is no longer a draft. Only the status, paid date, due date and notes can be changed.',
        InvoiceStatusTransitionNotAllowed::KEY => 'The status of the invoice can not be changed to the given status.',
        InvoiceCanNotBeDeleted::KEY => 'Only draft invoices can be deleted. Cancel the invoice instead.',
        InvoiceRecipientIsLocked::KEY => 'The invoice recipient is used by an invoice that is no longer a draft and can not be changed. Duplicate the recipient instead.',
        TimeEntryIsInvoiced::KEY => 'The time entry is part of an invoice and can not be changed or deleted. Remove it from the invoice first.',
        EInvoicingNotAvailable::KEY => 'E-invoicing is not available yet.',
    ],
];
