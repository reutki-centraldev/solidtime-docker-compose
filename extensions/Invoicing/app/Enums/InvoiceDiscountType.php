<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Enums;

enum InvoiceDiscountType: string
{
    /**
     * Discount amount in hundredths of a percent (2000 = 20.00%).
     */
    case Percentage = 'percentage';

    /**
     * Discount amount in cents of the invoice currency.
     */
    case Fixed = 'fixed';

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_map(fn (InvoiceDiscountType $type): string => $type->value, self::cases());
    }
}
