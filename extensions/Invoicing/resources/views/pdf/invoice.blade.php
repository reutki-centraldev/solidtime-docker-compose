@php
    /** @var \Extensions\Invoicing\App\Models\Invoice $invoice */
    /** @var \Extensions\Invoicing\App\Models\InvoiceRecipient $recipient */
    $sellerAddress = array_filter([
        $invoice->seller_address_line_1,
        $invoice->seller_address_line_2,
        $invoice->seller_address_line_3,
        trim(($invoice->seller_address_post_code ?? '').' '.($invoice->seller_address_city ?? '')),
        $sellerCountry,
    ], fn ($line) => $line !== null && $line !== '');
    $recipientAddress = array_filter([
        $recipient->address_line_1,
        $recipient->address_line_2,
        $recipient->address_line_3,
        trim(($recipient->address_post_code ?? '').' '.($recipient->address_city ?? '')),
        $recipientCountry,
    ], fn ($line) => $line !== null && $line !== '');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"/>
    <title>{{ __('invoicing::invoice.pdf.title') }} {{ $invoice->reference }}</title>
    <style>
        @font-face {
            font-family: 'Outfit';
            src: url('outfit.ttf');
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            font-family: 'Outfit', 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 10.5px;
            line-height: 1.45;
            color: #18181b;
        }

        .muted {
            color: #71717a;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 24px;
            border-bottom: 2px solid #18181b;
        }

        .header .logo img {
            max-height: 64px;
            max-width: 220px;
            object-fit: contain;
        }

        .header .seller-name-large {
            font-size: 20px;
            font-weight: 600;
        }

        .header .seller {
            text-align: right;
            font-size: 9.5px;
        }

        .header .seller .name {
            font-size: 11px;
            font-weight: 600;
            color: #18181b;
        }

        .addresses {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-top: 32px;
        }

        .sender-line {
            font-size: 8px;
            color: #71717a;
            border-bottom: 1px solid #e4e4e7;
            padding-bottom: 2px;
            margin-bottom: 8px;
            display: inline-block;
        }

        .recipient .name {
            font-size: 12px;
            font-weight: 600;
        }

        .label {
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-size: 8px;
            color: #71717a;
            margin-bottom: 4px;
        }

        .meta {
            border-collapse: collapse;
            min-width: 220px;
        }

        .meta td {
            padding: 2px 0;
            vertical-align: top;
        }

        .meta td.key {
            color: #71717a;
            padding-right: 16px;
        }

        .meta td.value {
            text-align: right;
            font-weight: 500;
        }

        h1 {
            font-size: 24px;
            font-weight: 600;
            margin-top: 36px;
            letter-spacing: -0.01em;
        }

        h1 .reference {
            color: #71717a;
            font-weight: 400;
        }

        .stamp {
            display: inline-block;
            margin-left: 12px;
            padding: 2px 8px;
            border: 1.5px solid currentColor;
            border-radius: 4px;
            font-size: 11px;
            letter-spacing: 0.08em;
            vertical-align: middle;
        }

        .stamp.cancelled {
            color: #b91c1c;
        }

        .stamp.paid {
            color: #15803d;
        }

        table.lines {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        table.lines thead th {
            text-align: left;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #71717a;
            font-weight: 500;
            padding: 8px 6px;
            border-bottom: 1px solid #d4d4d8;
        }

        table.lines tbody td {
            padding: 9px 6px;
            border-bottom: 1px solid #f4f4f5;
            vertical-align: top;
        }

        table.lines tbody tr {
            page-break-inside: avoid;
        }

        table.lines .num {
            text-align: right;
            white-space: nowrap;
        }

        table.lines .pos {
            width: 28px;
            color: #71717a;
        }

        table.lines .line-name {
            font-weight: 500;
        }

        table.lines .line-description {
            color: #71717a;
            font-size: 9.5px;
            white-space: pre-line;
            margin-top: 2px;
        }

        .totals-wrapper {
            display: flex;
            justify-content: flex-end;
            margin-top: 16px;
            page-break-inside: avoid;
        }

        table.totals {
            border-collapse: collapse;
            min-width: 260px;
        }

        table.totals td {
            padding: 4px 6px;
        }

        table.totals td.amount {
            text-align: right;
            white-space: nowrap;
        }

        table.totals tr.total td {
            border-top: 2px solid #18181b;
            padding-top: 8px;
            font-size: 13px;
            font-weight: 600;
        }

        .reverse-charge {
            margin-top: 12px;
            font-size: 9.5px;
            color: #3f3f46;
            text-align: right;
        }

        .info {
            display: flex;
            gap: 32px;
            margin-top: 36px;
            page-break-inside: avoid;
        }

        .info .block {
            flex: 1;
        }

        .info .block .text {
            white-space: pre-line;
        }

        .payment-table td {
            padding: 1px 0;
        }

        .payment-table td.key {
            color: #71717a;
            padding-right: 12px;
        }

        .footer-text {
            margin-top: 36px;
            padding-top: 12px;
            border-top: 1px solid #e4e4e7;
            font-size: 9px;
            color: #52525b;
            white-space: pre-line;
            page-break-inside: avoid;
        }

        /* Compact layout: smaller type and spacing, title next to the meta data */
        body.layout-compact {
            font-size: 9.5px;
            line-height: 1.35;
        }

        .layout-compact .header {
            padding-bottom: 12px;
            border-bottom-width: 1px;
        }

        .layout-compact .header .logo img {
            max-height: 40px;
        }

        .layout-compact .header .seller-name-large {
            font-size: 15px;
        }

        .layout-compact .addresses {
            margin-top: 16px;
        }

        .layout-compact h1 {
            font-size: 16px;
            margin-top: 18px;
        }

        .layout-compact table.lines {
            margin-top: 10px;
        }

        .layout-compact table.lines thead th {
            padding: 5px 4px;
        }

        .layout-compact table.lines tbody td {
            padding: 4px 4px;
        }

        .layout-compact table.lines .line-description {
            font-size: 8.5px;
            margin-top: 0;
        }

        .layout-compact table.totals tr.total td {
            font-size: 11px;
            border-top-width: 1px;
        }

        .layout-compact .info,
        .layout-compact .footer-text {
            margin-top: 18px;
        }
    </style>
</head>
<body class="layout-{{ $invoice->layout->value }}">
<div class="header">
    <div class="logo">
        @if($logo !== null)
            <img src="{{ $logo }}" alt="{{ $invoice->seller_name }}"/>
        @else
            <div class="seller-name-large">{{ $invoice->seller_name }}</div>
        @endif
    </div>
    <div class="seller">
        <div class="name">{{ $invoice->seller_name }}</div>
        @foreach($sellerAddress as $line)
            <div class="muted">{{ $line }}</div>
        @endforeach
        @if($invoice->seller_phone)
            <div class="muted">{{ __('invoicing::invoice.pdf.phone') }}: {{ $invoice->seller_phone }}</div>
        @endif
        @if($invoice->seller_email)
            <div class="muted">{{ $invoice->seller_email }}</div>
        @endif
        @if($invoice->seller_vatin)
            <div class="muted">{{ __('invoicing::invoice.pdf.vatin') }}: {{ $invoice->seller_vatin }}</div>
        @endif
    </div>
</div>

<div class="addresses">
    <div class="recipient">
        <div class="sender-line">{{ implode(' · ', array_filter([$invoice->seller_name, $invoice->seller_address_line_1, trim(($invoice->seller_address_post_code ?? '').' '.($invoice->seller_address_city ?? ''))])) }}</div>
        <div class="label">{{ __('invoicing::invoice.pdf.bill_to') }}</div>
        <div class="name">{{ $recipient->name }}</div>
        @foreach($recipientAddress as $line)
            <div>{{ $line }}</div>
        @endforeach
        @if($recipient->vatin)
            <div class="muted">{{ __('invoicing::invoice.pdf.vatin') }}: {{ $recipient->vatin }}</div>
        @endif
        @if($recipient->email)
            <div class="muted">{{ $recipient->email }}</div>
        @endif
    </div>
    <table class="meta">
        <tr>
            <td class="key">{{ __('invoicing::invoice.pdf.reference') }}</td>
            <td class="value">{{ $invoice->reference }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('invoicing::invoice.pdf.date') }}</td>
            <td class="value">{{ $date }}</td>
        </tr>
        @if($dueAt !== null)
            <tr>
                <td class="key">{{ __('invoicing::invoice.pdf.due_at') }}</td>
                <td class="value">{{ $dueAt }}</td>
            </tr>
        @endif
        @if($periodStart !== null || $periodEnd !== null)
            <tr>
                <td class="key">{{ __('invoicing::invoice.pdf.billing_period') }}</td>
                <td class="value">{{ $periodStart ?? '' }}@if($periodStart !== null && $periodEnd !== null) – @endif{{ $periodEnd ?? '' }}</td>
            </tr>
        @endif
        @if($paidDate !== null && $invoice->status === \Extensions\Invoicing\App\Enums\InvoiceStatus::Paid)
            <tr>
                <td class="key">{{ __('invoicing::invoice.pdf.paid_date') }}</td>
                <td class="value">{{ $paidDate }}</td>
            </tr>
        @endif
    </table>
</div>

<h1>
    {{ __('invoicing::invoice.pdf.invoice') }} <span class="reference">{{ $invoice->reference }}</span>
    @if($invoice->status === \Extensions\Invoicing\App\Enums\InvoiceStatus::Cancelled)
        <span class="stamp cancelled">{{ __('invoicing::invoice.pdf.status_cancelled') }}</span>
    @elseif($invoice->status === \Extensions\Invoicing\App\Enums\InvoiceStatus::Paid)
        <span class="stamp paid">{{ __('invoicing::invoice.pdf.status_paid') }}</span>
    @endif
</h1>

<table class="lines">
    <thead>
    <tr>
        <th class="pos">{{ __('invoicing::invoice.pdf.position') }}</th>
        <th>{{ __('invoicing::invoice.pdf.description') }}</th>
        <th class="num">{{ __('invoicing::invoice.pdf.quantity') }}</th>
        <th class="num">{{ __('invoicing::invoice.pdf.unit_price') }}</th>
        <th class="num">{{ __('invoicing::invoice.pdf.amount') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($lines as $index => $line)
        <tr>
            <td class="pos">{{ $index + 1 }}</td>
            <td>
                <div class="line-name">{{ $line['name'] }}</div>
                @if($line['description'] !== null && $line['description'] !== '')
                    <div class="line-description">{{ $line['description'] }}</div>
                @endif
            </td>
            <td class="num">{{ $line['quantity'] }}</td>
            <td class="num">{{ $line['unit_price'] }}</td>
            <td class="num">{{ $line['total'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<div class="totals-wrapper">
    <table class="totals">
        <tr>
            <td>{{ __('invoicing::invoice.pdf.subtotal') }}</td>
            <td class="amount">{{ $subtotal }}</td>
        </tr>
        @if($discount !== null)
            <tr>
                <td>{{ __('invoicing::invoice.pdf.discount') }}@if($discountLabel !== null) ({{ $discountLabel }})@endif</td>
                <td class="amount">−{{ $discount }}</td>
            </tr>
            <tr>
                <td>{{ __('invoicing::invoice.pdf.net') }}</td>
                <td class="amount">{{ $net }}</td>
            </tr>
        @endif
        <tr>
            <td>{{ __('invoicing::invoice.pdf.tax') }} ({{ $taxLabel }})</td>
            <td class="amount">{{ $tax }}</td>
        </tr>
        <tr class="total">
            <td>{{ __('invoicing::invoice.pdf.total') }}</td>
            <td class="amount">{{ $total }}</td>
        </tr>
    </table>
</div>
@if($invoice->is_eu_reverse_charge)
    <div class="reverse-charge">{{ __('invoicing::invoice.pdf.reverse_charge') }}</div>
@endif

@if($invoice->payment_terms || $invoice->payment_iban || $invoice->notes)
    <div class="info">
        @if($invoice->payment_terms || $invoice->payment_iban)
            <div class="block">
                <div class="label">{{ __('invoicing::invoice.pdf.payment') }}</div>
                @if($invoice->payment_terms)
                    <div class="text">{{ $invoice->payment_terms }}</div>
                @endif
                @if($invoice->payment_iban)
                    <table class="payment-table" style="margin-top: 6px;">
                        <tr>
                            <td class="key">{{ __('invoicing::invoice.pdf.payment_iban') }}</td>
                            <td>{{ $invoice->payment_iban }}</td>
                        </tr>
                        <tr>
                            <td class="key">{{ __('invoicing::invoice.pdf.payment_reference') }}</td>
                            <td>{{ $invoice->reference }}</td>
                        </tr>
                    </table>
                @endif
            </div>
        @endif
        @if($invoice->notes)
            <div class="block">
                <div class="label">{{ __('invoicing::invoice.pdf.notes') }}</div>
                <div class="text">{{ $invoice->notes }}</div>
            </div>
        @endif
    </div>
@endif

@if($invoice->footer)
    <div class="footer-text">{{ $invoice->footer }}</div>
@endif
</body>
</html>
