@php
    use App\Support\Quantity\Decimal;
@endphp

<x-filament-widgets::widget>
    <section class="lumbung-report-card">
        <header class="lumbung-dashboard-list-header">
            <h3>{{ __('reports.dashboard.low_stock') }}</h3>
            <span>
                @if ($firstPurchaseUrl)
                    <a href="{{ $firstPurchaseUrl }}" class="lumbung-report-link">{{ __('reports.dashboard.create_purchase') }}</a>
                    ·
                @endif
                <a href="{{ $allUrl }}" class="lumbung-report-link">{{ __('reports.dashboard.see_all') }}</a>
            </span>
        </header>
        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('inventory.fields.product') }}</th>
                        <th>{{ __('inventory.fields.warehouse') }}</th>
                        <th class="lumbung-money">{{ __('reports.dashboard.remaining') }}</th>
                        <th class="lumbung-money">{{ __('reports.columns.minimum') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row['product'] }}</td>
                            <td>{{ $row['warehouse'] }}</td>
                            <td class="lumbung-money lumbung-dashboard-danger">{{ Decimal::display($row['quantity']) }} {{ $row['unit'] }}</td>
                            <td class="lumbung-money">{{ Decimal::display($row['minimum']) }} {{ $row['unit'] }}</td>
                            <td class="lumbung-money">
                                @if ($url = $purchaseUrl($row['product_id']))
                                    <a href="{{ $url }}" class="lumbung-report-link">{{ __('reports.dashboard.create_purchase') }}</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="lumbung-report-empty">{{ __('reports.dashboard.low_stock_empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-filament-widgets::widget>
