@php
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-widgets::widget>
    @if ($newSaleUrl)
        <div class="lumbung-dashboard-cta">
            <x-filament::button tag="a" :href="$newSaleUrl" size="xl" icon="heroicon-o-plus">
                {{ __('reports.dashboard.cashier.new_cash_sale') }}
            </x-filament::button>
        </div>
    @endif

    <section class="lumbung-report-card">
        <header class="lumbung-dashboard-list-header">
            <h3>{{ __('reports.dashboard.cashier.recent') }}</h3>
        </header>
        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('reports.columns.date') }}</th>
                        <th>{{ __('reports.columns.document') }}</th>
                        <th>{{ __('sales.fields.customer') }}</th>
                        <th>{{ __('reports.columns.status') }}</th>
                        <th class="lumbung-money">{{ __('sales.fields.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $row)
                        <tr>
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td><a href="{{ $this->invoiceUrl($row['id']) }}" class="lumbung-report-link">{{ $row['number'] }}</a></td>
                            <td>{{ $row['customer'] }}</td>
                            <td>{{ $row['status'] }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($row['total']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="lumbung-report-empty">{{ __('reports.dashboard.cashier.recent_empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-filament-widgets::widget>
