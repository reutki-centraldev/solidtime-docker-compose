<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Service;

use App\Enums\CurrencyFormat;
use App\Enums\NumberFormat;
use App\Exceptions\Api\PdfRendererIsNotConfiguredException;
use App\Models\Organization;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Service\InvoicePdfRenderer;
use Extensions\Invoicing\Tests\Unit\InvoicingTestCase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InvoicePdfRenderer::class)]
class InvoicePdfRendererTest extends InvoicingTestCase
{
    public function test_render_html_contains_all_parts_of_the_invoice(): void
    {
        // Arrange
        $this->mockPublicStorage();
        Storage::disk(config('filesystems.public'))->put('invoice-logos/logo.png', base64_decode(self::PNG_BASE64, true));
        $organization = Organization::factory()->create([
            'number_format' => NumberFormat::ThousandsPointDecimalComma,
            'currency_format' => CurrencyFormat::ISOCodeAfterWithSpace,
        ]);
        $recipient = $this->createRecipient($organization, [
            'name' => 'Customer GmbH',
            'address_line_1' => 'Customer Street 5',
            'address_post_code' => '10115',
            'address_city' => 'Berlin',
            'address_country' => 'DE',
            'vatin' => 'DE123456789',
        ]);
        $invoice = $this->createInvoice($organization, [
            'invoice_recipient_id' => $recipient->getKey(),
            'reference' => '2026-0042',
            'seller_name' => 'ACME e.U.',
            'seller_address_line_1' => 'Main Street 1',
            'seller_address_post_code' => '1010',
            'seller_address_city' => 'Vienna',
            'seller_address_country' => 'AT',
            'seller_vatin' => 'ATU12345678',
            'seller_logo_path' => 'invoice-logos/logo.png',
            'date' => '2026-11-30',
            'due_at' => '2026-12-14',
            'billing_period_start' => '2026-11-01',
            'billing_period_end' => '2026-11-30',
            'currency' => 'EUR',
            'tax_rate' => 2000,
            'discount_type' => InvoiceDiscountType::Fixed,
            'discount_amount' => 10000,
            'payment_iban' => 'AT611904300234573201',
            'payment_terms' => 'Payable within 14 days.',
            'notes' => 'Thank you for your business.',
            'footer' => 'ACME e.U. · Commercial register FN 123456a',
        ], [
            ['name' => 'Development', 'description' => 'Website relaunch', 'unit_price' => 12000, 'quantity' => '12.5'],
        ]);

        // Act
        $html = app(InvoicePdfRenderer::class)->renderHtml($invoice);

        // Assert
        $this->assertStringContainsString('ACME e.U.', $html);
        $this->assertStringContainsString('ATU12345678', $html);
        $this->assertStringContainsString('Austria', $html);
        $this->assertStringContainsString('Customer GmbH', $html);
        $this->assertStringContainsString('DE123456789', $html);
        $this->assertStringContainsString('Germany', $html);
        $this->assertStringContainsString('2026-0042', $html);
        $this->assertStringContainsString('Development', $html);
        $this->assertStringContainsString('Website relaunch', $html);
        $this->assertStringContainsString('12,5', $html);
        // 12.5 * 120.00 = 1,500.00; discount 100.00; net 1,400.00; tax 280.00; total 1,680.00
        $this->assertStringContainsString('1.500,00 EUR', $html);
        $this->assertStringContainsString('100,00 EUR', $html);
        $this->assertStringContainsString('1.400,00 EUR', $html);
        $this->assertStringContainsString('280,00 EUR', $html);
        $this->assertStringContainsString('1.680,00 EUR', $html);
        $this->assertStringContainsString('20%', $html);
        $this->assertStringContainsString('AT611904300234573201', $html);
        $this->assertStringContainsString('Payable within 14 days.', $html);
        $this->assertStringContainsString('Thank you for your business.', $html);
        $this->assertStringContainsString('Commercial register FN 123456a', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('Reverse charge', $html);
    }

    public function test_render_html_shows_reverse_charge_note_without_tax(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        $invoice = $this->createInvoice($organization, [
            'tax_rate' => 2000,
            'is_eu_reverse_charge' => true,
        ], [
            ['name' => 'Consulting', 'unit_price' => 10000, 'quantity' => '1'],
        ]);

        // Act
        $html = app(InvoicePdfRenderer::class)->renderHtml($invoice);

        // Assert
        $this->assertStringContainsString('Reverse charge', $html);
        $this->assertStringContainsString('(0%)', $html);
    }

    public function test_render_fails_if_gotenberg_is_not_configured(): void
    {
        // Arrange
        config(['services.gotenberg.url' => null]);
        $invoice = $this->createInvoice(Organization::factory()->create());

        // Assert
        $this->expectException(PdfRendererIsNotConfiguredException::class);

        // Act
        app(InvoicePdfRenderer::class)->render($invoice);
    }

    public function test_render_of_draft_creates_a_new_pdf_and_deletes_the_previous_one(): void
    {
        // Arrange
        $this->mockPrivateStorage();
        $history = [];
        $renderer = app(InvoicePdfRenderer::class)->withHttpClient($this->fakeGotenbergClient($history));
        $invoice = $this->createInvoice(Organization::factory()->create(), ['reference' => 'R-1']);

        // Act
        $firstPath = $renderer->render($invoice);
        $secondPath = $renderer->render($invoice->refresh());

        // Assert
        $this->assertCount(2, $history);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk(config('filesystems.private'))->assertMissing($firstPath);
        Storage::disk(config('filesystems.private'))->assertExists($secondPath);
        $this->assertSame('%PDF-1.4 fake pdf 2', Storage::disk(config('filesystems.private'))->get($secondPath));
        $this->assertSame($secondPath, $invoice->refresh()->pdf_path);
    }
}
