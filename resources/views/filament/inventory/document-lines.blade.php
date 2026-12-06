<div class="lumbung-report-wrap">
    <table @class(["lumbung-report", "lumbung-report-compact" => $compact ?? false])>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @class(['lumbung-money' => $column['numeric'] ?? false])>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $key => $column)
                        <td @class(['lumbung-money' => $column['numeric'] ?? false])>{{ $row[$key] ?? '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @if (isset($total))
            <tfoot>
                <tr>
                    <th colspan="{{ count($columns) - 1 }}">{{ __('inventory.fields.total_value') }}</th>
                    <th class="lumbung-money">{{ $total }}</th>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
