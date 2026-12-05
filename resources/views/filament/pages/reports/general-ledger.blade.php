@php
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    <section class="lumbung-report-card">
        @if ($result === null)
            <p class="lumbung-report-empty">{{ __('accounting.reports.choose_account') }}</p>
        @else
            <header class="lumbung-report-header">
                <div>
                    <h2>{{ $result->account->label() }}</h2>
                    <p>
                        {{ __('accounting.reports.period_label', ['from' => $from->format('d/m/Y'), 'until' => $until->format('d/m/Y')]) }}
                        · {{ $branchLabel }}
                        · {{ __('accounting.account.fields.normal_balance') }} {{ $result->account->normal_balance->label() }}
                    </p>
                </div>
            </header>

            <div class="lumbung-report-wrap">
                <table class="lumbung-report">
                    <thead>
                        <tr>
                            <th>{{ __('accounting.journal.fields.date') }}</th>
                            <th>{{ __('accounting.journal.fields.number') }}</th>
                            <th>{{ __('accounting.journal.fields.description') }}</th>
                            <th class="lumbung-money">{{ __('accounting.journal.fields.debit') }}</th>
                            <th class="lumbung-money">{{ __('accounting.journal.fields.credit') }}</th>
                            <th class="lumbung-money">{{ __('accounting.reports.balance') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="lumbung-report-group">
                            <td>{{ $from->format('d/m/Y') }}</td>
                            <td></td>
                            <td>{{ __('accounting.reports.opening_balance') }}</td>
                            <td></td>
                            <td></td>
                            <td class="lumbung-money">{{ $this->displayBalance($result->account, $result->opening) }}</td>
                        </tr>
                        @forelse ($result->rows as $row)
                            <tr>
                                <td>{{ $row->date->format('d/m/Y') }}</td>
                                <td>
                                    @if ($canOpenJournal)
                                        <a href="{{ $this->journalUrl($row->journalId) }}" class="lumbung-report-link">{{ $row->number }}</a>
                                    @else
                                        {{ $row->number }}
                                    @endif
                                </td>
                                <td>
                                    {{ $row->description }}
                                    @if ($row->memo)
                                        <span class="lumbung-report-muted">· {{ $row->memo }}</span>
                                    @endif
                                </td>
                                <td class="lumbung-money">{{ $row->debit->isZero() ? '' : Rupiah::display($row->debit) }}</td>
                                <td class="lumbung-money">{{ $row->credit->isZero() ? '' : Rupiah::display($row->credit) }}</td>
                                <td class="lumbung-money">{{ $this->displayBalance($result->account, $row->balance) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="lumbung-report-empty">{{ __('accounting.reports.empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">{{ __('accounting.reports.total') }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result->totalDebit) }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($result->totalCredit) }}</th>
                            <th></th>
                        </tr>
                        <tr>
                            <th colspan="5">{{ __('accounting.reports.closing_balance') }}</th>
                            <th class="lumbung-money">{{ $this->displayBalance($result->account, $result->closing) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($result->rows->hasPages())
                <div class="lumbung-report-pagination">
                    <x-filament::pagination :paginator="$result->rows" />
                </div>
            @endif
        @endif
    </section>
</x-filament-panels::page>
