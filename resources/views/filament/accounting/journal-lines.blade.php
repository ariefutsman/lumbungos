<div class="lumbung-report-wrap">
    <table class="lumbung-report">
        <thead>
            <tr>
                <th>{{ __('accounting.journal.fields.account') }}</th>
                <th>{{ __('accounting.journal.fields.memo') }}</th>
                <th class="lumbung-money">{{ __('accounting.journal.fields.debit') }}</th>
                <th class="lumbung-money">{{ __('accounting.journal.fields.credit') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line['account'] }}</td>
                    <td>{{ $line['memo'] }}</td>
                    <td class="lumbung-money">{{ $line['debit'] }}</td>
                    <td class="lumbung-money">{{ $line['credit'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="2">{{ __('accounting.reports.total') }}</th>
                <th class="lumbung-money">{{ $totalDebit }}</th>
                <th class="lumbung-money">{{ $totalCredit }}</th>
            </tr>
        </tfoot>
    </table>
</div>
