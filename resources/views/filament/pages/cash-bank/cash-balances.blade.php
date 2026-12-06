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
                <h2>{{ __('cash.balance.title') }}</h2>
                <p>{{ __('cash.balance.as_of') }} {{ $asOf->format('d/m/Y') }} · {{ $help }}</p>
            </div>
        </header>

        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('cash.fields.cash_bank_account') }}</th>
                        <th>{{ __('cash.fields.kind') }}</th>
                        <th>{{ __('sales.fields.branch') }}</th>
                        <th class="lumbung-money">{{ __('accounting.reports.balance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($url = $this->ledgerUrl($row['account_id'], $row['branch_id']))
                        <tr>
                            <td>
                                @if ($url)
                                    <a href="{{ $url }}" class="lumbung-report-link">{{ $row['code'] }} · {{ $row['name'] }}</a>
                                @else
                                    {{ $row['code'] }} · {{ $row['name'] }}
                                @endif
                            </td>
                            <td>{{ $row['type'] }}</td>
                            <td>{{ $row['branch'] ?? __('cash.balance.shared') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($row['balance']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="lumbung-report-empty">{{ __('cash.balance.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows !== [])
                    <tfoot>
                        <tr>
                            <th colspan="3">{{ __('cash.balance.total') }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($total) }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
</x-filament-panels::page>
