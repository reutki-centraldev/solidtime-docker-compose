<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

/**
 * Totals of an invoice in cents.
 */
readonly class InvoiceTotals
{
    public function __construct(
        public int $subtotal,
        public int $discountTotal,
        public int $net,
        public int $taxTotal,
        public int $total,
    ) {}
}
