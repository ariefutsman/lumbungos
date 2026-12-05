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
                <h2>{{ __('accounting.reports.trial_balance') }}</h2>
                <p>{{ __('accounting.reports.as_of_label', ['date' => $asOf->format('d/m/Y')]) }} · {{ $branchLabel }}</p>
            </div>
            <x-filament::badge :color="$report->isBalanced() ? 'success' : 'danger'">
                {{ $report->isBalanced() ? __('accounting.reports.balanced') : __('accounting.reports.unbalanced') }}
            </x-filament::badge>
        </header>

        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('accounting.account.fields.code') }}</th>
                        <th>{{ __('accounting.account.fields.name') }}</th>
                        <th class="lumbung-money">{{ __('accounting.journal.fields.debit') }}</th>
                        <th class="lumbung-money">{{ __('accounting.journal.fields.credit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report->rows as $row)
                        <tr>
                            <td>{{ $row->account->code }}</td>
                            <td>{{ $row->account->name }}</td>
                            <td class="lumbung-money">{{ $row->debit()->isZero() ? '' : Rupiah::display($row->debit()) }}</td>
                            <td class="lumbung-money">{{ $row->credit()->isZero() ? '' : Rupiah::display($row->credit()) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="lumbung-report-empty">{{ __('accounting.reports.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2">{{ __('accounting.reports.total') }}</th>
                        <th class="lumbung-money">{{ Rupiah::display($report->totalDebit) }}</th>
                        <th class="lumbung-money">{{ Rupiah::display($report->totalCredit) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</x-filament-panels::page>
