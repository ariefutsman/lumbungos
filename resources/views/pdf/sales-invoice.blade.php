@php
    use App\Domain\Sales\Enums\SalesInvoiceKind;
    use App\Support\Formatting\Rupiah;
    use App\Support\Quantity\Decimal;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        @page { margin: 36px 40px; }
        body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2a2a; }
        h1 { font-size: 18px; color: #0F3D3E; margin: 0; letter-spacing: 1px; }
        .muted { color: #5b6b6a; }
        .header td { vertical-align: top; }
        .company { font-size: 13px; font-weight: bold; color: #0F3D3E; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 2px 0; }
        .lines { margin-top: 18px; }
        .lines th { background: #0F3D3E; color: #fff; text-align: left; padding: 6px 8px; font-weight: bold; }
        .lines th.num { text-align: right; }
        .lines td { padding: 6px 8px; border-bottom: 1px solid #e3e9e7; }
        .num { text-align: right; white-space: nowrap; }
        .totals { width: 46%; margin-left: 54%; margin-top: 12px; }
        .totals td { padding: 4px 8px; }
        .totals .strong td { font-weight: bold; border-top: 1px solid #0F3D3E; color: #0F3D3E; }
        .rule { border-top: 2px solid #0F3D3E; margin: 14px 0 12px; }
        .sign { margin-top: 48px; width: 40%; margin-left: 60%; text-align: center; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 60px;"><img src="{{ $logo }}" style="width: 48px; height: 48px;" alt=""></td>
            <td>
                <div class="company">{{ $company->name }}</div>
                @if ($company->address)<div class="muted">{{ $company->address }}</div>@endif
                @if ($company->phone)<div class="muted">{{ $company->phone }}</div>@endif
                @if ($company->npwp)<div class="muted">NPWP {{ $company->npwp }}</div>@endif
            </td>
            <td style="text-align: right;">
                <h1>{{ __('sales.invoice.title') }}</h1>
                <div style="font-size: 12px; margin-top: 4px;">{{ $invoice->number }}</div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <div class="muted">{{ __('sales.invoice.bill_to') }}</div>
                <div style="font-weight: bold; font-size: 12px;">{{ $invoice->customer->name }}</div>
                @if ($invoice->customer->address)<div>{{ $invoice->customer->address }}</div>@endif
                @if ($invoice->customer->npwp)<div>NPWP {{ $invoice->customer->npwp }}</div>@endif
            </td>
            <td style="vertical-align: top;">
                <table class="meta">
                    <tr><td class="muted">{{ __('sales.fields.date') }}</td><td class="num">{{ $invoice->date->format('d/m/Y') }}</td></tr>
                    @if ($invoice->kind === SalesInvoiceKind::Cash)
                        <tr><td class="muted">{{ __('sales.fields.kind') }}</td><td class="num">{{ $invoice->kind->label() }}</td></tr>
                    @else
                        <tr><td class="muted">{{ __('sales.fields.due_date') }}</td><td class="num">{{ $invoice->due_date->format('d/m/Y') }}</td></tr>
                    @endif
                    @if ($invoice->reference)<tr><td class="muted">{{ __('sales.fields.reference') }}</td><td class="num">{{ $invoice->reference }}</td></tr>@endif
                    @if ($invoice->tax_invoice_number)<tr><td class="muted">{{ __('sales.fields.tax_invoice_number') }}</td><td class="num">{{ $invoice->tax_invoice_number }}</td></tr>@endif
                </table>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th>{{ __('sales.fields.product') }}</th>
                <th class="num">{{ __('sales.fields.quantity') }}</th>
                <th class="num">{{ __('sales.fields.unit_price') }}</th>
                <th class="num">{{ __('sales.fields.discount_total') }}</th>
                <th class="num">{{ __('sales.fields.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        {{ $line->product?->name }}
                        @if ($line->notes)<div class="muted">{{ $line->notes }}</div>@endif
                    </td>
                    <td class="num">{{ Decimal::display((string) $line->quantity) }} {{ $line->unit?->code }}</td>
                    <td class="num">{{ Rupiah::display($line->unit_price) }}</td>
                    <td class="num">{{ $line->discount->isZero() ? '–' : Rupiah::display($line->discount) }}</td>
                    <td class="num">{{ Rupiah::display($line->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('sales.fields.subtotal') }}</td><td class="num">{{ Rupiah::display($invoice->subtotal) }}</td></tr>
        @if (! $invoice->line_discount->plus($invoice->document_discount)->isZero())
            <tr><td>{{ __('sales.fields.discount_total') }}</td><td class="num">−{{ Rupiah::display($invoice->line_discount->plus($invoice->document_discount)) }}</td></tr>
        @endif
        <tr><td>{{ __('sales.fields.dpp') }}</td><td class="num">{{ Rupiah::display($invoice->dpp) }}</td></tr>
        @if ($invoice->vat_rate_id)
            <tr><td>{{ __('sales.fields.vat') }} ({{ $invoice->vatRate?->effectiveRateLabel() }})</td><td class="num">{{ Rupiah::display($invoice->vat) }}</td></tr>
        @endif
        <tr class="strong"><td>{{ __('sales.fields.total') }}</td><td class="num">{{ Rupiah::display($invoice->total) }}</td></tr>
        @if ($invoice->withholding_rate_id)
            <tr><td>{{ __('sales.fields.withholding') }} ({{ $invoice->withholdingRate?->effectiveRateLabel() }})</td><td class="num">−{{ Rupiah::display($invoice->withholding) }}</td></tr>
        @endif
    </table>

    @if ($invoice->notes)
        <p style="margin-top: 18px;"><span class="muted">{{ __('sales.fields.notes') }}:</span> {{ $invoice->notes }}</p>
    @endif

    <div class="sign">
        <div class="muted">{{ __('sales.invoice.signature') }}</div>
        <div style="margin-top: 56px; border-top: 1px solid #5b6b6a; padding-top: 4px;">{{ $company->name }}</div>
    </div>
</body>
</html>
