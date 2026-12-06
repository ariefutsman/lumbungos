@php
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    <section class="lumbung-report-card">
        <header class="lumbung-report-header">
            <div>
                <h2>{{ __('purchasing.aging_report.title') }}</h2>
                <p>{{ __('sales.fields.as_of') }} {{ $asOf->format('d/m/Y') }}</p>
            </div>
        </header>

        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('purchasing.fields.supplier') }}</th>
                        @foreach ($buckets as $bucket)
                            <th class="lumbung-money">{{ __('sales.aging.'.$bucket) }}</th>
                        @endforeach
                        <th class="lumbung-money">{{ __('sales.fields.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($url = $this->cardUrl($row['supplier']?->id))
                        <tr>
                            <td>
                                @if ($url)
                                    <a href="{{ $url }}" class="lumbung-report-link">{{ $row['supplier']?->label() }}</a>
                                @else
                                    {{ $row['supplier']?->label() }}
                                @endif
                            </td>
                            @foreach ($buckets as $bucket)
                                <td class="lumbung-money">{{ $row['buckets'][$bucket]->isZero() ? '–' : Rupiah::display($row['buckets'][$bucket]) }}</td>
                            @endforeach
                            <td class="lumbung-money">{{ Rupiah::display($row['total']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($buckets) + 2 }}" class="lumbung-report-empty">{{ __('purchasing.aging_report.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr>
                            <th>{{ __('sales.fields.total') }}</th>
                            @foreach ($buckets as $bucket)
                                <th class="lumbung-money">{{ Rupiah::display($totals[$bucket]) }}</th>
                            @endforeach
                            <th class="lumbung-money">{{ Rupiah::display($grandTotal) }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
</x-filament-panels::page>
