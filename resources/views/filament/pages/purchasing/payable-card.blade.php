@php
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    <section class="lumbung-report-card">
        @if ($result === null)
            <p class="lumbung-report-empty">{{ __('purchasing.card.pick_supplier') }}</p>
        @else
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ $selectedSupplier->label() }}</h2>
                    <p>{{ __('accounting.reports.period_label', ['from' => $from->format('d/m/Y'), 'until' => $until->format('d/m/Y')]) }}</p>
                </div>
            </header>

            <div class="lumbung-report-wrap">
                <table class="lumbung-report">
                    <thead>
                        <tr>
                            <th>{{ __('sales.fields.date') }}</th>
                            <th>{{ __('sales.fields.number') }}</th>
                            <th>{{ __('sales.fields.description') }}</th>
                            <th class="lumbung-money">{{ __('sales.fields.debit') }}</th>
                            <th class="lumbung-money">{{ __('sales.fields.credit') }}</th>
                            <th class="lumbung-money">{{ __('sales.fields.balance') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="lumbung-report-group">
                            <td>{{ $from->format('d/m/Y') }}</td>
                            <td colspan="4">{{ __('sales.fields.opening_balance') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($result['opening']) }}</td>
                        </tr>
                        @forelse ($result['rows'] as $row)
                            @php($url = $this->sourceUrl($row))
                            <tr>
                                <td>{{ $row->date->format('d/m/Y') }}</td>
                                <td>
                                    @if ($url)
                                        <a href="{{ $url }}" class="lumbung-report-link">{{ $row->reference ?? $row->number }}</a>
                                    @else
                                        {{ $row->reference ?? $row->number }}
                                    @endif
                                </td>
                                <td>{{ $row->description }}</td>
                                <td class="lumbung-money">{{ $row->debit->isZero() ? '' : Rupiah::display($row->debit) }}</td>
                                <td class="lumbung-money">{{ $row->credit->isZero() ? '' : Rupiah::display($row->credit) }}</td>
                                <td class="lumbung-money">{{ Rupiah::display($row->balance) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="lumbung-report-empty">{{ __('purchasing.card.empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">{{ __('sales.fields.closing_balance') }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result['debit']) }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result['credit']) }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result['closing']) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>

    @if ($result !== null && $open->isNotEmpty())
        <section class="lumbung-report-card">
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ __('purchasing.card.outstanding') }}</h2>
                    <p>{{ $until->format('d/m/Y') }}</p>
                </div>
            </header>
            <div class="lumbung-report-wrap">
                <table class="lumbung-report">
                    <thead>
                        <tr>
                            <th>{{ __('sales.fields.number') }}</th>
                            <th>{{ __('sales.fields.date') }}</th>
                            <th>{{ __('sales.fields.due_date') }}</th>
                            <th class="lumbung-money">{{ __('sales.fields.days_overdue') }}</th>
                            <th class="lumbung-money">{{ __('purchasing.fields.amount_due') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($open as $invoice)
                            <tr>
                                <td>{{ $invoice->number }}</td>
                                <td>{{ \Carbon\CarbonImmutable::parse($invoice->date)->format('d/m/Y') }}</td>
                                <td>{{ \Carbon\CarbonImmutable::parse($invoice->due_date)->format('d/m/Y') }}</td>
                                <td class="lumbung-money">{{ $invoice->days > 0 ? $invoice->days : '–' }}</td>
                                <td class="lumbung-money">{{ Rupiah::display($invoice->outstanding) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4">{{ __('sales.fields.total') }}</th>
                            <th class="lumbung-money">{{ Rupiah::display(\App\Support\Money\Money::sum($open->pluck('outstanding')->all())) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endif
</x-filament-panels::page>
