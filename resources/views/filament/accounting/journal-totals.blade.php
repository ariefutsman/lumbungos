<div class="lumbung-journal-totals">
    <div>
        <span>{{ __('accounting.journal.total_debit') }}</span>
        <strong class="lumbung-money">{{ $debit }}</strong>
    </div>
    <div>
        <span>{{ __('accounting.journal.total_credit') }}</span>
        <strong class="lumbung-money">{{ $credit }}</strong>
    </div>
    <div @class(['lumbung-journal-totals-ok' => $balanced, 'lumbung-journal-totals-off' => ! $balanced && ! $empty])>
        <span>{{ $balanced ? __('accounting.journal.balanced') : __('accounting.journal.difference') }}</span>
        <strong class="lumbung-money">{{ $difference }}</strong>
    </div>
</div>
