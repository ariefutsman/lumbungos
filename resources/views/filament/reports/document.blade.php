@php
    use App\Domain\Reporting\Enums\RowStyle;
    use App\Domain\Reporting\Services\ReportFormatter;

    $limit = (int) config('reports.display_row_limit');
@endphp

<section class="lumbung-report-card">
    <header class="lumbung-report-header">
        <div>
            <h2>{{ $document->title }}</h2>
            @if ($document->subtitle !== [])
                <p>{{ implode(' · ', $document->subtitle) }}</p>
            @endif
        </div>
        @if ($document->badges !== [])
            <div class="lumbung-report-badges">
                @foreach ($document->badges as $label => $color)
                    <span class="lumbung-badge lumbung-badge-{{ $color }}">{{ $label }}</span>
                @endforeach
            </div>
        @endif
    </header>

    @foreach ($document->sections as $section)
        @if ($section->title)
            <h3 class="lumbung-report-section-title">{{ $section->title }}</h3>
        @endif
        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        @foreach ($section->columns as $column)
                            <th @class(['lumbung-money' => $column->format->isNumeric()])>{{ $column->label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse (array_slice($section->rows, 0, $limit) as $row)
                        <tr @class(['lumbung-row-'.$row->style->value => $row->style !== RowStyle::Normal])>
                            @foreach ($section->columns as $index => $column)
                                @php $value = $row->cells[$index] ?? null; @endphp
                                <td @class([
                                    'lumbung-money' => $column->format->isNumeric(),
                                    'lumbung-negative' => ReportFormatter::isNegative($value, $column->format),
                                ]) @if ($index === 0 && $row->indent > 0) style="padding-left: {{ 24 + 20 * $row->indent }}px" @endif>
                                    @if ($index === 0 && $row->url)
                                        <a href="{{ $row->url }}" class="lumbung-report-link">{{ ReportFormatter::display($value, $column->format) }}</a>
                                    @else
                                        {{ ReportFormatter::display($value, $column->format) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($section->columns) }}" class="lumbung-report-empty">{{ $section->emptyText ?? __('reports.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (count($section->rows) > $limit)
            <p class="lumbung-report-note">{{ __('reports.display_truncated', ['shown' => number_format($limit, 0, ',', '.'), 'total' => number_format(count($section->rows), 0, ',', '.')]) }}</p>
        @endif
        @if ($section->note)
            <p class="lumbung-report-note">{{ $section->note }}</p>
        @endif
    @endforeach
</section>
