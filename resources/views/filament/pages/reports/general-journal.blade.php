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
                <h2>{{ __('accounting.reports.general_journal') }}</h2>
                <p>{{ __('accounting.reports.period_label', ['from' => $from->format('d/m/Y'), 'until' => $until->format('d/m/Y')]) }} · {{ $branchLabel }}</p>
            </div>
        </header>

        <div class="lumbung-report-wrap">
            <table class="lumbung-report">
                <thead>
                    <tr>
                        <th>{{ __('accounting.journal.fields.date') }}</th>
                        <th>{{ __('accounting.journal.fields.number') }}</th>
                        <th>{{ __('accounting.journal.fields.account') }}</th>
                        <th class="lumbung-money">{{ __('accounting.journal.fields.debit') }}</th>
                        <th class="lumbung-money">{{ __('accounting.journal.fields.credit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($journals as $journal)
                        <tr class="lumbung-report-group">
                            <td>{{ $journal->date->format('d/m/Y') }}</td>
                            <td>{{ $journal->number }}</td>
                            <td colspan="3">
                                {{ $journal->description }}
                                @if ($journal->isVoid())
                                    <x-filament::badge color="danger" size="sm" class="lumbung-inline-badge">{{ $journal->status->label() }}</x-filament::badge>
                                @endif
                            </td>
                        </tr>
                        @foreach ($journal->lines as $line)
                            <tr>
                                <td></td>
                                <td></td>
                                <td @class(['lumbung-report-indent' => $line->credit->isPositive()])>
                                    {{ $line->account?->label() }}
                                    @if ($line->memo)
                                        <span class="lumbung-report-muted">· {{ $line->memo }}</span>
                                    @endif
                                </td>
                                <td class="lumbung-money">{{ $line->debit->isZero() ? '' : Rupiah::display($line->debit) }}</td>
                                <td class="lumbung-money">{{ $line->credit->isZero() ? '' : Rupiah::display($line->credit) }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="5" class="lumbung-report-empty">{{ __('accounting.reports.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3">{{ __('accounting.reports.total') }}</th>
                        <th class="lumbung-money">{{ Rupiah::display($totals['debit']) }}</th>
                        <th class="lumbung-money">{{ Rupiah::display($totals['credit']) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($journals->hasPages())
            <div class="lumbung-report-pagination">
                <x-filament::pagination :paginator="$journals" />
            </div>
        @endif
    </section>
</x-filament-panels::page>
