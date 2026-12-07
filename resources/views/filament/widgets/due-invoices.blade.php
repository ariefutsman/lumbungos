@php
    use App\Support\Formatting\Rupiah;
    use App\Support\Formatting\TanggalIndonesia;
@endphp

<x-filament-widgets::widget>
    <section class="lumbung-report-card lumbung-dashboard-list">
        <header class="lumbung-dashboard-list-header">
            <h3>{{ __('reports.dashboard.due_invoices') }}</h3>
            <a href="{{ $allUrl }}" class="lumbung-report-link">{{ __('reports.dashboard.see_all') }}</a>
        </header>
        <ul>
            @forelse ($invoices as $invoice)
                <li>
                    <div>
                        <a href="{{ $this->invoiceUrl($invoice['id']) }}" class="lumbung-dashboard-strong">{{ $invoice['customer'] }}</a>
                        <span class="lumbung-muted">{{ $invoice['number'] }} · {{ __('reports.dashboard.due_on', ['date' => TanggalIndonesia::short($invoice['due_date'])]) }}</span>
                    </div>
                    <span class="lumbung-money lumbung-dashboard-strong">{{ Rupiah::display($invoice['amount_due']) }}</span>
                </li>
            @empty
                <li class="lumbung-report-empty">{{ __('reports.dashboard.due_invoices_empty') }}</li>
            @endforelse
        </ul>
    </section>
</x-filament-widgets::widget>
