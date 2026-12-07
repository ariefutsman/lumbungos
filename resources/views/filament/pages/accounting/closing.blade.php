@php
    use App\Filament\Support\PeriodLinks;
    use App\Support\Formatting\Rupiah;
@endphp

<x-filament-panels::page>
    <section class="lumbung-report-card">
        <header class="lumbung-report-header">
            <div>
                <h2>{{ __('period.page.checklist') }}</h2>
                <p>
                    @if ($next)
                        {{ __('period.page.next_period', ['period' => $next->label()]) }} · {{ __('period.page.checklist_help') }}
                    @else
                        {{ __('period.page.no_open_period') }}
                    @endif
                </p>
            </div>
            @if ($checklist)
                <div>
                    @if (! $checklist->canClose())
                        <span class="lumbung-badge lumbung-badge-danger">{{ __('period.page.blocked') }}</span>
                    @elseif ($checklist->warnings() !== [])
                        <span class="lumbung-badge lumbung-badge-warning">{{ __('period.page.with_warnings') }}</span>
                    @else
                        <span class="lumbung-badge lumbung-badge-success">{{ __('period.page.ready') }}</span>
                    @endif
                </div>
            @endif
        </header>

        @if ($checklist)
            <ul class="lumbung-checklist">
                @foreach ($checklist->items as $item)
                    <li @class(['lumbung-checklist-item', 'is-passed' => $item->passed, 'is-blocker' => $item->blocks(), 'is-warning' => $item->warns()])>
                        <span class="lumbung-checklist-icon" aria-hidden="true">
                            {{ $item->passed ? __('period.page.passed_icon') : ($item->blocks() ? __('period.page.blocker_icon') : __('period.page.warning_icon')) }}
                        </span>
                        <div>
                            <strong>{{ $item->title() }}</strong>
                            <p>{{ $item->message }}</p>
                            @if (! $item->passed && $item->details !== [])
                                <ul class="lumbung-checklist-details">
                                    @foreach (array_slice($item->details, 0, 20) as $detail)
                                        @php($url = PeriodLinks::url($detail['model']))
                                        <li>
                                            @if ($detail['date'])
                                                <span class="lumbung-muted">{{ $detail['date']->format('d/m/Y') }}</span> ·
                                            @endif
                                            @if ($url)
                                                <a href="{{ $url }}" class="lumbung-report-link">{{ $detail['label'] }}</a>
                                            @else
                                                {{ $detail['label'] }}
                                            @endif
                                        </li>
                                    @endforeach
                                    @if (count($item->details) > 20)
                                        <li class="lumbung-muted">+{{ count($item->details) - 20 }}</li>
                                    @endif
                                </ul>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="lumbung-report-card">
        <header class="lumbung-report-header">
            <div><h2>{{ __('period.page.years') }}</h2></div>
        </header>
        <div class="lumbung-report-wrap">
            <table class="lumbung-report lumbung-report-compact">
                <thead>
                    <tr>
                        <th>{{ __('accounting.fiscal_year.fields.name') }}</th>
                        <th>{{ __('period.page.periods') }}</th>
                        <th>{{ __('accounting.fiscal_year.fields.status') }}</th>
                        <th class="lumbung-money">{{ __('period.page.net_income') }}</th>
                        <th>{{ __('period.page.closing_journal') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($years as $year)
                        @php($preview = $previews[$year->id] ?? null)
                        <tr>
                            <td>
                                {{ $year->name }}
                                <small class="lumbung-muted">{{ $year->starts_on->format('d/m/Y') }} – {{ $year->ends_on->format('d/m/Y') }}</small>
                            </td>
                            <td>{{ $year->closed_periods_count }}/{{ $year->periods_count }} {{ __('period.page.status_closed') }}</td>
                            <td>
                                @if ($year->isClosed())
                                    <span class="lumbung-badge">{{ __('period.page.status_closed') }}</span>
                                    <small class="lumbung-muted">{{ __('period.page.closed_by', ['user' => $year->closer?->name ?? '–', 'time' => $year->closed_at?->format('d/m/Y H:i') ?? '–']) }}</small>
                                @else
                                    <span class="lumbung-badge lumbung-badge-success">{{ __('period.page.status_open') }}</span>
                                    @if ($year->reopened_at)
                                        <small class="lumbung-muted">{{ __('period.page.reopened_info', ['time' => $year->reopened_at->format('d/m/Y H:i'), 'user' => $year->reopener?->name ?? '–', 'reason' => $year->reopen_reason]) }}</small>
                                    @endif
                                @endif
                            </td>
                            <td class="lumbung-money">{{ $preview ? Rupiah::display($preview->netIncome) : '–' }}</td>
                            <td>
                                @if ($year->closingJournal)
                                    <a href="{{ $this->journalUrl($year->closing_journal_id) }}" class="lumbung-report-link">{{ $year->closingJournal->number }}</a>
                                @else
                                    –
                                @endif
                            </td>
                            <td class="lumbung-actions-cell">
                                @if ($preview && auth()->user()->can('close', $year))
                                    {{ ($this->closeYearAction)(['year' => $year->id]) }}
                                @endif
                                @if (auth()->user()->can('reopen', $year))
                                    {{ ($this->reopenYearAction)(['year' => $year->id]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="lumbung-report-card">
        <header class="lumbung-report-header">
            <div><h2>{{ __('period.page.closed_periods') }}</h2></div>
        </header>
        <div class="lumbung-report-wrap">
            <table class="lumbung-report lumbung-report-compact">
                <thead>
                    <tr>
                        <th>{{ __('accounting.fiscal_year.fields.period') }}</th>
                        <th>{{ __('period.page.status_closed') }}</th>
                        <th>{{ __('period.page.balances_count') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($closedPeriods as $period)
                        <tr>
                            <td>{{ $period->label() }}</td>
                            <td>{{ __('period.page.closed_by', ['user' => $period->closer?->name ?? '–', 'time' => $period->closed_at?->format('d/m/Y H:i') ?? '–']) }}</td>
                            <td>{{ $period->balances_count }}</td>
                            <td class="lumbung-actions-cell">
                                @if (! $period->fiscalYear->isClosed() && auth()->user()->can('reopen', $period))
                                    {{ ($this->reopenPeriodAction)(['period' => $period->id]) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="lumbung-report-empty">{{ __('period.page.none_closed') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-filament-panels::page>
