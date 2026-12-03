<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /**
     * Human readable, translated label of the status.
     */
    public function label(): string
    {
        return __('invoicing::enums.invoice_status.'.$this->value);
    }

    /**
     * @return array<InvoiceStatus>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Sent, self::Paid, self::Cancelled],
            self::Sent => [self::Paid, self::Cancelled],
            self::Paid => [self::Sent],
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(InvoiceStatus $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    /**
     * Only drafts can be edited freely; other statuses only allow a few fields to be changed.
     */
    public function isContentEditable(): bool
    {
        return $this === self::Draft;
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_map(fn (InvoiceStatus $status): string => $status->value, self::cases());
    }
}
