@php
    /** @var \Extensions\Invoicing\App\Models\Invoice $invoice */
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 8px;
            color: #71717a;
            margin: 0 0.6in 0.3in 0.6in;
            width: calc(100% - 1.2in);
            -webkit-print-color-adjust: exact;
        }

        .row {
            display: flex;
            justify-content: space-between;
            border-top: 1px solid #e4e4e7;
            padding-top: 6px;
        }
    </style>
</head>
<body>
<div class="row">
    <span>{{ $invoice->seller_name }} · {{ __('invoicing::invoice.pdf.invoice') }} {{ $invoice->reference }}</span>
    <span>{{ __('invoicing::invoice.pdf.page') }} <span class="pageNumber"></span> {{ __('invoicing::invoice.pdf.of') }} <span class="totalPages"></span></span>
</div>
</body>
</html>
