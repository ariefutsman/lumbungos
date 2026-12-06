@php
    use App\Support\Formatting\Rupiah;
    use App\Support\Quantity\Decimal;
@endphp

<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    <section class="lumbung-report-card">
        @if ($result === null)
            <p class="lumbung-report-empty">{{ __('inventory.card.choose') }}</p>
        @else
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ $warehouseName }}</h2>
                    <p>{{ __('accounting.reports.period_label', ['from' => $from->format('d/m/Y'), 'until' => $until->format('d/m/Y')]) }}</p>
                </div>
            </header>

            <div class="lumbung-report-wrap">
                <table class="lumbung-report lumbung-report-compact">
                    <thead>
                        <tr>
                            <th>{{ __('inventory.fields.date') }}</th>
                            <th>{{ __('inventory.fields.number') }} · {{ __('inventory.fields.movement_type') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.qty_in') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.qty_out') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.unit_cost') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.value') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.balance_qty') }}</th>
                            <th class="lumbung-money">{{ __('inventory.fields.balance_value') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="lumbung-report-group">
                            <td>{{ $from->format('d/m/Y') }}</td>
                            <td></td>
                            <td colspan="4">{{ __('accounting.reports.opening_balance') }}</td>
                            <td class="lumbung-money">{{ Decimal::display($result['opening']->qty) }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($result['opening']->value) }}</td>
                        </tr>
                        @forelse ($result['rows'] as $row)
                            @php($url = $this->sourceUrl($row))
                            <tr>
                                <td>{{ $row->date->format('d/m/Y') }}</td>
                                <td>
                                    @if ($url)
                                        <a href="{{ $url }}" class="lumbung-report-link">{{ $this->sourceNumber($row) }}</a>
                                    @else
                                        {{ $this->sourceNumber($row) }}
                                    @endif
                                    <span class="lumbung-report-muted">· {{ $row->type->label() }}</span>
                                </td>
                                <td class="lumbung-money">{{ $row->isIncoming() ? Decimal::display((string) $row->qty_in) : '' }}</td>
                                <td class="lumbung-money">{{ $row->isIncoming() ? '' : Decimal::display((string) $row->qty_out) }}</td>
                                <td class="lumbung-money">{{ Decimal::display((string) $row->unit_cost, 2) }}</td>
                                <td class="lumbung-money">{{ ($row->isIncoming() ? '' : '−').Rupiah::display($row->total_cost) }}</td>
                                <td class="lumbung-money">{{ Decimal::display((string) $row->balance_qty) }}</td>
                                <td class="lumbung-money">{{ Rupiah::display($row->balance_value) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="lumbung-report-empty">{{ __('accounting.reports.empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6">{{ __('accounting.reports.closing_balance') }}</th>
                            <th class="lumbung-money">{{ Decimal::display($result['closing']->qty) }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result['closing']->value) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($result['rows']->hasPages())
                <div class="lumbung-report-pagination">
                    <x-filament::pagination :paginator="$result['rows']" />
                </div>
            @endif
        @endif
    </section>
</x-filament-panels::page>
