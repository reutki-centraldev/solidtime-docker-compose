<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Enums;

/**
 * Built-in PDF layouts of an invoice.
 */
enum InvoiceLayout: string
{
    /**
     * Large header with logo, one line per entry with description
     */
    case Classic = 'classic';

    /**
     * Smaller type and spacing, fits more lines on one page
     */
    case Compact = 'compact';

    public function label(): string
    {
        return __('invoicing::enums.invoice_layout.'.$this->value);
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_map(fn (InvoiceLayout $layout): string => $layout->value, self::cases());
    }
}
