@php
    use App\Domain\Accounting\Models\Account;
    use App\Domain\Tenancy\Models\Branch;
    use App\Support\Formatting\Rupiah;
@endphp

@if ($preview)
    @php
        $accounts = Account::query()->withTrashed()->whereKey(array_map(fn ($line) => $line->accountId, $preview->lines))->get()->keyBy('id');
        $branches = Branch::query()->withTrashed()->pluck('name', 'id');
    @endphp
    <div class="lumbung-preview">
        @if ($preview->blockers !== [])
            <p class="lumbung-badge lumbung-badge-danger">{{ __('period.year.blockers') }}: {{ implode('; ', $preview->blockers) }}</p>
        @endif

        <p>
            <strong>{{ __('period.page.net_income') }}:</strong> {{ Rupiah::display($preview->netIncome) }}
            @if (! $preview->drawing->isZero())
                · <strong>{{ __('period.page.drawing') }}:</strong> {{ Rupiah::display($preview->drawing) }}
            @endif
        </p>

        @if ($preview->lines === [])
            <p class="lumbung-muted">{{ __('period.year.no_lines') }}</p>
        @else
            <div class="lumbung-report-wrap">
                <table class="lumbung-report lumbung-report-compact">
                    <thead>
                        <tr>
                            <th>{{ __('accounting.journal.fields.branch') }}</th>
                            <th>{{ __('accounting.journal.fields.account') }}</th>
                            <th class="lumbung-money">{{ __('accounting.journal.fields.debit') }}</th>
                            <th class="lumbung-money">{{ __('accounting.journal.fields.credit') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($preview->lines as $line)
                            <tr>
                                <td>{{ $branches[$line->branchId] ?? '–' }}</td>
                                <td>{{ $accounts[$line->accountId]?->label() }}</td>
                                <td class="lumbung-money">{{ $line->debit->isZero() ? '' : Rupiah::display($line->debit) }}</td>
                                <td class="lumbung-money">{{ $line->credit->isZero() ? '' : Rupiah::display($line->credit) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2"></th>
                            <th class="lumbung-money">{{ Rupiah::display($preview->totalDebit()) }}</th>
                            <th class="lumbung-money">{{ Rupiah::display($preview->totalCredit()) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
@endif
