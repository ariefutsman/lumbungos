@php
    use App\Filament\Support\BankOptions;
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    @if ($report === null)
        <section class="lumbung-report-card">
            <p class="lumbung-report-empty">{{ __('bank.reconciliation.no_account') }}</p>
        </section>
    @else
        @php($difference = $report->difference())
        <section class="lumbung-report-card">
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ $report->cashBank->label() }}</h2>
                    <p>
                        {{ __('bank.reconciliation.as_of', ['date' => $report->date->format('d/m/Y')]) }}
                        @if ($report->firstStatementDate)
                            · {{ __('bank.reconciliation.since', ['date' => $report->firstStatementDate->format('d/m/Y')]) }}
                        @endif
                    </p>
                </div>
                <div>
                    @if ($difference === null)
                        <span class="lumbung-badge lumbung-badge-warning">{{ __('bank.reconciliation.need_bank_balance') }}</span>
                    @elseif ($difference->isZero())
                        <span class="lumbung-badge lumbung-badge-success">{{ __('bank.reconciliation.balanced') }}</span>
                    @else
                        <span class="lumbung-badge lumbung-badge-danger">{{ __('bank.reconciliation.unbalanced') }}</span>
                    @endif
                </div>
            </header>

            <div class="lumbung-report-wrap">
                <table class="lumbung-report">
                    <tbody>
                        <tr>
                            <td>
                                {{ __('bank.reconciliation.bank_balance') }}
                                <small class="lumbung-muted">
                                    {{ $report->bankBalance === null ? __('bank.reconciliation.bank_balance_missing') : ($report->bankBalanceFromStatement ? __('bank.reconciliation.from_statement') : __('bank.reconciliation.from_manual')) }}
                                </small>
                            </td>
                            <td class="lumbung-money">{{ $report->bankBalance === null ? '–' : Rupiah::display($report->bankBalance) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __('bank.reconciliation.less_bank_only_in') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($report->bankOnlyIn->negated()) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __('bank.reconciliation.add_bank_only_out') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($report->bankOnlyOut) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __('bank.reconciliation.add_book_only_in') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($report->bookOnlyIn) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __('bank.reconciliation.less_book_only_out') }}</td>
                            <td class="lumbung-money">{{ Rupiah::display($report->bookOnlyOut->negated()) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>{{ __('bank.reconciliation.adjusted_bank') }}</th>
                            <th class="lumbung-money">{{ $report->adjustedBankBalance() === null ? '–' : Rupiah::display($report->adjustedBankBalance()) }}</th>
                        </tr>
                        <tr>
                            <th>{{ __('bank.reconciliation.book_balance') }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($report->bookBalance) }}</th>
                        </tr>
                        <tr>
                            <th>{{ __('bank.reconciliation.difference') }}</th>
                            <th class="lumbung-money">{{ $difference === null ? '–' : Rupiah::display($difference) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <section class="lumbung-report-card">
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ __('bank.reconciliation.bank_only') }} ({{ $report->bankOnly->count() }})</h2>
                    <p>{{ __('bank.reconciliation.bank_only_help') }} <a href="{{ $linesUrl }}" class="lumbung-report-link">{{ __('bank.statement.title') }}</a></p>
                </div>
            </header>
            <div class="lumbung-report-wrap">
                <table class="lumbung-report lumbung-report-compact">
                    <thead>
                        <tr>
                            <th>{{ __('bank.fields.date') }}</th>
                            <th>{{ __('bank.fields.description') }}</th>
                            <th class="lumbung-money">{{ __('bank.fields.in') }}</th>
                            <th class="lumbung-money">{{ __('bank.fields.out') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report->bankOnly as $line)
                            <tr>
                                <td>{{ $line->date->format('d/m/Y') }}</td>
                                <td>{{ $line->description }}</td>
                                <td class="lumbung-money">{{ $line->amount_in->isZero() ? '' : Rupiah::display($line->amount_in) }}</td>
                                <td class="lumbung-money">{{ $line->amount_out->isZero() ? '' : Rupiah::display($line->amount_out) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="lumbung-report-empty">{{ __('bank.reconciliation.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="lumbung-report-card">
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ __('bank.reconciliation.book_only') }} ({{ $report->bookOnly->count() }})</h2>
                    <p>{{ __('bank.reconciliation.book_only_help') }}</p>
                </div>
            </header>
            <div class="lumbung-report-wrap">
                <table class="lumbung-report lumbung-report-compact">
                    <thead>
                        <tr>
                            <th>{{ __('bank.fields.date') }}</th>
                            <th>{{ __('bank.fields.book') }}</th>
                            <th class="lumbung-money">{{ __('bank.fields.in') }}</th>
                            <th class="lumbung-money">{{ __('bank.fields.out') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report->bookOnly as $line)
                            <tr>
                                <td>{{ $line->date->format('d/m/Y') }}</td>
                                <td>{{ implode(' · ', array_filter([$line->journal?->number, $line->journal?->reference, $line->memo ?: $line->journal?->description])) }}</td>
                                <td class="lumbung-money">{{ $line->debit->isZero() ? '' : Rupiah::display($line->debit) }}</td>
                                <td class="lumbung-money">{{ $line->credit->isZero() ? '' : Rupiah::display($line->credit) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="lumbung-report-empty">{{ __('bank.reconciliation.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="lumbung-report-card">
            <header class="lumbung-report-header">
                <div><h2>{{ __('bank.reconciliation.history') }}</h2></div>
            </header>
            <div class="lumbung-report-wrap">
                <table class="lumbung-report lumbung-report-compact">
                    <thead>
                        <tr>
                            <th>{{ __('bank.reconciliation.date') }}</th>
                            <th class="lumbung-money">{{ __('bank.reconciliation.bank_balance') }}</th>
                            <th class="lumbung-money">{{ __('bank.reconciliation.book_balance') }}</th>
                            <th>{{ __('bank.fields.notes') }}</th>
                            <th>{{ __('bank.reconciliation.by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $item)
                            <tr>
                                <td>{{ $item->date->format('d/m/Y') }}</td>
                                <td class="lumbung-money">{{ Rupiah::display($item->bank_balance) }}</td>
                                <td class="lumbung-money">{{ Rupiah::display($item->book_balance) }}</td>
                                <td>{{ $item->notes ?? '–' }}</td>
                                <td>{{ $item->creator?->name ?? '–' }} · {{ $item->created_at->format('d/m/Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="lumbung-report-empty">{{ __('bank.reconciliation.history_empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-filament-panels::page>
