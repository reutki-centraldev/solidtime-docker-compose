<?php

declare(strict_types=1);

return [
    'time_entries_already_invoiced' => 'At least one of the time entries is already part of an invoice.',
    'time_entry_not_invoiceable' => 'The time entry can not be invoiced. Only stopped, billable work time entries of the organization can be invoiced.',
    'reference_already_exists' => 'An invoice with this reference already exists.',
    'invoice_recipient_is_archived' => 'The invoice recipient is archived.',
    'invoice_entry_does_not_belong_to_invoice' => 'The entry does not belong to this invoice.',
    'country' => 'The :attribute must be a valid ISO 3166-1 alpha-2 country code (for example "AT").',
    'reference_format' => 'The reference format must contain the sequence placeholder {SEQ:n} exactly once and a year placeholder ({YYYY} or {YY}).',
    'total_too_large' => 'The total of the invoice is too large.',
    'percentage_discount_max' => 'A percentage discount can not be higher than 100% (10000).',
    'entities' => [
        'invoice' => 'invoice',
        'invoice_recipient' => 'invoice recipient',
        'invoice_entry' => 'invoice entry',
    ],
];
