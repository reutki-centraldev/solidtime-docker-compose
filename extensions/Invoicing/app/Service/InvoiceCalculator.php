<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;

/**
 * Calculates invoice totals.
 * Money is in integer cents, tax rates and percentage discounts are in hundredths of a percent (2000 = 20.00%).
 * All roundings are "half up".
 */
class InvoiceCalculator
{
    private const int PERCENT_BASE = 10000;

    /**
     * Total of one line: round(unit_price * quantity).
     */
    public function lineTotal(int $unitPrice, string|int|float $quantity): int
    {
        return BigDecimal::of($unitPrice)
            ->multipliedBy(BigDecimal::of((string) $quantity))
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * @param  iterable<array{unit_price: int, quantity: string|int|float}>  $lines
     */
    public function calculate(iterable $lines, InvoiceDiscountType $discountType, int $discountAmount, int $taxRate, bool $isEuReverseCharge): InvoiceTotals
    {
        $subtotal = BigInteger::zero();
        foreach ($lines as $line) {
            $subtotal = $subtotal->plus($this->lineTotal($line['unit_price'], $line['quantity']));
        }

        if ($discountType === InvoiceDiscountType::Fixed) {
            $discountTotal = $subtotal->isLessThan($discountAmount) ? $subtotal : BigInteger::of($discountAmount);
        } else {
            $discountTotal = $subtotal->toBigDecimal()
                ->multipliedBy($discountAmount)
                ->dividedBy(self::PERCENT_BASE, 0, RoundingMode::HalfUp)
                ->toBigInteger();
            if ($discountTotal->isGreaterThan($subtotal)) {
                $discountTotal = $subtotal;
            }
        }

        $net = $subtotal->minus($discountTotal);

        if ($isEuReverseCharge) {
            $taxTotal = BigInteger::zero();
        } else {
            $taxTotal = $net->toBigDecimal()
                ->multipliedBy($taxRate)
                ->dividedBy(self::PERCENT_BASE, 0, RoundingMode::HalfUp)
                ->toBigInteger();
        }

        $total = $net->plus($taxTotal);

        return new InvoiceTotals(
            subtotal: $subtotal->toInt(),
            discountTotal: $discountTotal->toInt(),
            net: $net->toInt(),
            taxTotal: $taxTotal->toInt(),
            total: $total->toInt(),
        );
    }

    /**
     * Calculates the totals of the invoice from its (persisted) entries and stores them on the model (without saving).
     */
    public function applyTotals(Invoice $invoice): InvoiceTotals
    {
        $lines = $invoice->entries()
            ->get(['unit_price', 'quantity'])
            ->map(fn (InvoiceEntry $entry): array => [
                'unit_price' => $entry->unit_price,
                'quantity' => $entry->quantity,
            ]);

        $totals = $this->calculate(
            $lines,
            $invoice->discount_type,
            $invoice->discount_amount,
            $invoice->tax_rate,
            $invoice->is_eu_reverse_charge
        );

        $invoice->subtotal = $totals->subtotal;
        $invoice->discount_total = $totals->discountTotal;
        $invoice->tax_total = $totals->taxTotal;
        $invoice->total = $totals->total;

        return $totals;
    }
}
