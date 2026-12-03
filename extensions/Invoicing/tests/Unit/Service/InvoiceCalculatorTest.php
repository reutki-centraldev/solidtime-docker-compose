<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Service;

use Brick\Math\Exception\IntegerOverflowException;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Service\InvoiceCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(InvoiceCalculator::class)]
class InvoiceCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{0: array<array{unit_price: int, quantity: string|int|float}>, 1: InvoiceDiscountType, 2: int, 3: int, 4: bool, 5: array{int, int, int, int, int}}>
     */
    public static function totalsProvider(): array
    {
        return [
            'no lines' => [[], InvoiceDiscountType::Fixed, 0, 2000, false, [0, 0, 0, 0, 0]],
            'simple with tax' => [[['unit_price' => 10000, 'quantity' => '2']], InvoiceDiscountType::Fixed, 0, 2000, false, [20000, 0, 20000, 4000, 24000]],
            'fractional quantity rounds half up per line' => [[['unit_price' => 333, 'quantity' => '1.5']], InvoiceDiscountType::Fixed, 0, 0, false, [500, 0, 500, 0, 500]],
            'four decimal hours' => [[['unit_price' => 9000, 'quantity' => '0.3333']], InvoiceDiscountType::Fixed, 0, 0, false, [3000, 0, 3000, 0, 3000]],
            'fixed discount' => [[['unit_price' => 10000, 'quantity' => 1]], InvoiceDiscountType::Fixed, 2500, 2000, false, [10000, 2500, 7500, 1500, 9000]],
            'fixed discount is capped at subtotal' => [[['unit_price' => 1000, 'quantity' => 1]], InvoiceDiscountType::Fixed, 5000, 2000, false, [1000, 1000, 0, 0, 0]],
            'percentage discount rounds half up' => [[['unit_price' => 999, 'quantity' => 1]], InvoiceDiscountType::Percentage, 1250, 0, false, [999, 125, 874, 0, 874]],
            'percentage discount 100%' => [[['unit_price' => 999, 'quantity' => 1]], InvoiceDiscountType::Percentage, 10000, 2000, false, [999, 999, 0, 0, 0]],
            'tax rounds half up' => [[['unit_price' => 1234, 'quantity' => 1]], InvoiceDiscountType::Fixed, 0, 1950, false, [1234, 0, 1234, 241, 1475]],
            'tax with two decimals in rate' => [[['unit_price' => 10000, 'quantity' => 1]], InvoiceDiscountType::Fixed, 0, 725, false, [10000, 0, 10000, 725, 10725]],
            'reverse charge has no tax' => [[['unit_price' => 10000, 'quantity' => 3]], InvoiceDiscountType::Fixed, 0, 2000, true, [30000, 0, 30000, 0, 30000]],
            'multiple lines' => [[
                ['unit_price' => 10000, 'quantity' => '10.5'],
                ['unit_price' => 2999, 'quantity' => 1],
            ], InvoiceDiscountType::Percentage, 1000, 2000, false, [107999, 10800, 97199, 19440, 116639]],
        ];
    }

    /**
     * @param  array<array{unit_price: int, quantity: string|int|float}>  $lines
     * @param  array{int, int, int, int, int}  $expected
     */
    #[DataProvider('totalsProvider')]
    public function test_calculate_returns_expected_totals(array $lines, InvoiceDiscountType $discountType, int $discountAmount, int $taxRate, bool $reverseCharge, array $expected): void
    {
        // Arrange
        $calculator = new InvoiceCalculator;

        // Act
        $totals = $calculator->calculate($lines, $discountType, $discountAmount, $taxRate, $reverseCharge);

        // Assert
        $this->assertSame($expected, [$totals->subtotal, $totals->discountTotal, $totals->net, $totals->taxTotal, $totals->total]);
    }

    public function test_calculate_fails_for_totals_that_do_not_fit_into_64_bit(): void
    {
        // Arrange
        $calculator = new InvoiceCalculator;

        // Assert
        $this->expectException(IntegerOverflowException::class);

        // Act
        $calculator->calculate([['unit_price' => 900000000000, 'quantity' => '99999999']], InvoiceDiscountType::Fixed, 0, 0, false);
    }

    public function test_line_total_rounds_half_up(): void
    {
        // Arrange
        $calculator = new InvoiceCalculator;

        // Act & Assert
        $this->assertSame(5, $calculator->lineTotal(1, '4.5'));
        $this->assertSame(4, $calculator->lineTotal(1, '4.4999'));
        $this->assertSame(0, $calculator->lineTotal(1000, 0));
        $this->assertSame(1500, $calculator->lineTotal(1000, 1.5));
    }
}
