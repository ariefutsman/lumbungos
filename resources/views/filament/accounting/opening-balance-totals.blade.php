<div class="lumbung-journal-totals">
    <div>
        <span>{{ __('accounting.opening_balance.equity_preview') }}</span>
        <strong class="lumbung-money">
            @if ($equityDebit !== '')
                {{ __('accounting.journal.fields.debit') }} {{ $equityDebit }}
            @elseif ($equityCredit !== '')
                {{ __('accounting.journal.fields.credit') }} {{ $equityCredit }}
            @else
                –
            @endif
        </strong>
    </div>
    <div>
        <span>{{ __('accounting.journal.total_debit') }}</span>
        <strong class="lumbung-money">{{ $debit }}</strong>
    </div>
    <div>
        <span>{{ __('accounting.journal.total_credit') }}</span>
        <strong class="lumbung-money">{{ $credit }}</strong>
    </div>
</div>
