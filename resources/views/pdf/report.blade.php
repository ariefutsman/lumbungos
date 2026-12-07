@php
    use App\Domain\Reporting\Enums\RowStyle;
    use App\Domain\Reporting\Services\ReportFormatter;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }}</title>
    <style>
        @page { margin: 32px 36px 44px; }
        body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1f2a2a; }
        h1 { font-size: 16pt; color: #0F3D3E; margin: 0; }
        h2 { font-size: 11pt; margin: 16px 0 6px; color: #1f2a2a; }
        .muted { color: #5b6b6a; }
        table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .company { font-size: 12pt; font-weight: bold; color: #0F3D3E; }
        .rule { border-top: 2px solid #0F3D3E; margin: 10px 0 10px; }
        .report th { border-bottom: 2px solid #0F3D3E; text-align: left; padding: 5px 6px; font-weight: bold; }
        .report th.num { text-align: right; }
        .report td { padding: 4px 6px; border-bottom: 1px solid #e3e9e7; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .neg { color: #B42318; }
        .heading td { font-weight: bold; background: #f3f6f5; }
        .subtotal td { font-weight: bold; }
        .total td { font-weight: bold; border-top: 1px solid #1f2a2a; border-bottom: 2px solid #1f2a2a; }
        .note { margin-top: 6px; font-style: italic; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 8px; font-size: 9pt; font-weight: bold; }
        .badge-success { background: #E7F4EC; color: #1E7F4F; }
        .badge-danger { background: #FDECEA; color: #B42318; }
        .badge-warning { background: #FEF3DC; color: #9A6B00; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 8.5pt; color: #5b6b6a; }
    </style>
</head>
<body>
    <div class="footer">{{ __('reports.printed_at', ['time' => $printedAt->format('d/m/Y H:i')]) }} · LumbungOS</div>

    <table class="header">
        <tr>
            <td style="width: 54px;"><img src="{{ $logo }}" style="width: 42px; height: 42px;" alt=""></td>
            <td>
                <div class="company">{{ $company->name }}</div>
                @if ($company->address)<div class="muted">{{ $company->address }}</div>@endif
                @if ($company->npwp)<div class="muted">NPWP {{ $company->npwp }}</div>@endif
                @if ($company->phone)<div class="muted">{{ $company->phone }}</div>@endif
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <h1>{{ $document->title }}</h1>
    @foreach ($document->subtitle as $line)
        <div class="muted">{{ $line }}</div>
    @endforeach
    @if ($document->badges !== [])
        <div style="margin-top: 6px;">
            @foreach ($document->badges as $label => $color)
                <span class="badge badge-{{ $color }}">{{ $label }}</span>
            @endforeach
        </div>
    @endif

    @foreach ($document->sections as $section)
        @if ($section->title)<h2>{{ $section->title }}</h2>@else<div style="height: 12px;"></div>@endif
        <table class="report">
            <thead>
                <tr>
                    @foreach ($section->columns as $column)
                        <th @class(['num' => $column->format->isNumeric()])>{{ $column->label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section->rows as $row)
                    <tr @class([$row->style->value => $row->style !== RowStyle::Normal])>
                        @foreach ($section->columns as $index => $column)
                            @php $value = $row->cells[$index] ?? null; @endphp
                            <td @class(['num' => $column->format->isNumeric(), 'neg' => ReportFormatter::isNegative($value, $column->format)])
                                @if ($index === 0 && $row->indent > 0) style="padding-left: {{ 6 + 14 * $row->indent }}px;" @endif>{{ ReportFormatter::display($value, $column->format) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section->columns) }}" class="muted">{{ $section->emptyText ?? __('reports.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($section->note)<div class="note muted">{{ $section->note }}</div>@endif
    @endforeach
</body>
</html>
