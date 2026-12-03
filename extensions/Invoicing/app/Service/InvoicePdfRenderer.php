<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use App\Enums\NumberFormat;
use App\Exceptions\Api\PdfRendererIsNotConfiguredException;
use App\Service\LocalizationService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Gotenberg\Gotenberg;
use Gotenberg\Stream;
use GuzzleHttp\Client;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\ISO3166\ISO3166;
use Psr\Http\Client\ClientInterface;
use Throwable;

/**
 * Renders invoices to PDF with Gotenberg (same setup as the PDF report export of the core).
 */
class InvoicePdfRenderer
{
    private ?ClientInterface $httpClient = null;

    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly InvoiceLogoStorage $logoStorage,
    ) {}

    /**
     * Use a specific HTTP client for the requests to Gotenberg (used in tests).
     */
    public function withHttpClient(ClientInterface $httpClient): self
    {
        $clone = clone $this;
        $clone->httpClient = $httpClient;

        return $clone;
    }

    public function isConfigured(): bool
    {
        return config('services.gotenberg.url') !== null;
    }

    /**
     * Renders the invoice and stores the PDF on the private disk.
     * Non-draft invoices reuse the stored PDF, until the invoice is changed (see InvoiceService::update).
     *
     * @return string Path of the PDF on the private disk
     *
     * @throws PdfRendererIsNotConfiguredException
     */
    public function render(Invoice $invoice): string
    {
        $disk = Storage::disk((string) config('filesystems.private'));
        if (! $invoice->isDraft() && $invoice->pdf_path !== null && $disk->exists($invoice->pdf_path)) {
            return $invoice->pdf_path;
        }
        if (! $this->isConfigured()) {
            throw new PdfRendererIsNotConfiguredException;
        }

        $html = $this->renderHtml($invoice);
        $footerHtml = view('invoicing::pdf.invoice-footer', [
            'invoice' => $invoice,
        ])->render();

        $request = Gotenberg::chromium((string) config('services.gotenberg.url'))
            ->pdf()
            ->assets(
                Stream::path(resource_path('pdf/Outfit-VariableFont_wght.ttf'), 'outfit.ttf'),
            )
            ->printBackground()
            ->margins(0.5, 0.8, 0.6, 0.6)
            ->paperSize('8.27', '11.7') // A4
            ->footer(Stream::string('footer', $footerHtml))
            ->html(Stream::string('body', $html));

        $response = Gotenberg::send($request, $this->httpClient ?? $this->defaultHttpClient());

        $path = 'invoices/'.$invoice->organization_id.'/'.$this->fileName($invoice).'-'.Str::uuid().'.pdf';
        $disk->put($path, $response->getBody()->getContents());

        $previousPath = $invoice->pdf_path;
        $invoice->pdf_path = $path;
        $invoice->disableAuditing();
        $invoice->saveQuietly();
        if ($previousPath !== null && $previousPath !== $path) {
            $disk->delete($previousPath);
        }

        return $path;
    }

    /**
     * Temporary download link of the PDF.
     */
    public function temporaryUrl(Invoice $invoice, string $path): string
    {
        return Storage::disk((string) config('filesystems.private'))
            ->temporaryUrl($path, Carbon::now()->addMinutes((int) config('invoicing.download_link_expiration_minutes', 5)), [
                'ResponseContentDisposition' => 'attachment; filename="'.$this->fileName($invoice).'.pdf"',
            ]);
    }

    public function renderHtml(Invoice $invoice): string
    {
        $invoice->loadMissing([
            'organization',
            'recipient',
            'entries' => function ($query): void {
                /** @var HasMany<InvoiceEntry, Invoice> $query */
                $query->orderBy('order_index')->orderBy('created_at');
            },
        ]);
        $localization = LocalizationService::forOrganization($invoice->organization);
        $money = fn (int $cents): string => $localization->formatCurrency(Money::ofMinor($cents, $invoice->currency));
        $percent = fn (int $hundredths): string => rtrim(rtrim(number_format($hundredths / 100, 2, '.', ''), '0'), '.').'%';

        $lines = $invoice->entries->map(fn (InvoiceEntry $entry): array => [
            'name' => $entry->name,
            'description' => $entry->description,
            'quantity' => $this->formatQuantity($invoice->organization->number_format, $entry->quantity),
            'unit_price' => $money($entry->unit_price),
            'total' => $money($this->calculator->lineTotal($entry->unit_price, $entry->quantity)),
        ])->all();

        $totals = $this->calculator->calculate(
            $invoice->entries->map(fn (InvoiceEntry $entry): array => ['unit_price' => $entry->unit_price, 'quantity' => $entry->quantity]),
            $invoice->discount_type,
            $invoice->discount_amount,
            $invoice->tax_rate,
            $invoice->is_eu_reverse_charge
        );

        return view('invoicing::pdf.invoice', [
            'invoice' => $invoice,
            'recipient' => $invoice->recipient,
            'logo' => $this->logoStorage->dataUri($invoice->seller_logo_path),
            'lines' => $lines,
            'subtotal' => $money($totals->subtotal),
            'discount' => $totals->discountTotal > 0 ? $money($totals->discountTotal) : null,
            'discountLabel' => $invoice->discount_type === InvoiceDiscountType::Percentage ? $percent($invoice->discount_amount) : null,
            'net' => $money($totals->net),
            'tax' => $money($totals->taxTotal),
            'taxLabel' => $percent($invoice->is_eu_reverse_charge ? 0 : $invoice->tax_rate),
            'total' => $money($totals->total),
            'date' => $localization->formatDate($invoice->date),
            'dueAt' => $invoice->due_at !== null ? $localization->formatDate($invoice->due_at) : null,
            'paidDate' => $invoice->paid_date !== null ? $localization->formatDate($invoice->paid_date) : null,
            'periodStart' => $invoice->billing_period_start !== null ? $localization->formatDate($invoice->billing_period_start) : null,
            'periodEnd' => $invoice->billing_period_end !== null ? $localization->formatDate($invoice->billing_period_end) : null,
            'sellerCountry' => $this->countryName($invoice->seller_address_country),
            'recipientCountry' => $this->countryName($invoice->recipient->address_country),
        ])->render();
    }

    /**
     * Formats a quantity with up to 4 decimal places (the core number formatting always uses 2).
     */
    public function formatQuantity(NumberFormat $numberFormat, string $quantity): string
    {
        [$thousandsSeparator, $decimalSeparator] = match ($numberFormat) {
            NumberFormat::ThousandsPointDecimalComma => ['.', ','],
            NumberFormat::ThousandsSpaceDecimalPoint => [' ', '.'],
            NumberFormat::ThousandsCommaDecimalPoint => [',', '.'],
            NumberFormat::ThousandsSpaceDecimalComma => [' ', ','],
            NumberFormat::ThousandsApostropheDecimalPoint => ['\'', '.'],
        };
        $value = (string) BigDecimal::of($quantity)->toScale(4, RoundingMode::HalfUp);
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');

        return number_format((int) $integer, 0, '', $thousandsSeparator).($fraction !== '' ? $decimalSeparator.$fraction : '');
    }

    public function fileName(Invoice $invoice): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $invoice->reference);

        return trim($name ?? '', '-') !== '' ? trim((string) $name, '-') : 'invoice';
    }

    private function countryName(?string $alpha2): ?string
    {
        if ($alpha2 === null) {
            return null;
        }
        try {
            return (new ISO3166)->alpha2($alpha2)['name'];
        } catch (Throwable) {
            return $alpha2;
        }
    }

    private function defaultHttpClient(): ClientInterface
    {
        return new Client([
            'auth' => config('services.gotenberg.basic_auth_username') !== null && config('services.gotenberg.basic_auth_password') !== null ? [
                config('services.gotenberg.basic_auth_username'),
                config('services.gotenberg.basic_auth_password'),
            ] : null,
        ]);
    }
}
