<dl class="lumbung-sales-totals">
    @foreach ($rows as $row)
        <div @class(['lumbung-sales-totals-strong' => $row['strong'] ?? false])>
            <dt>{{ $row['label'] }}</dt>
            <dd class="lumbung-money">{{ $row['value'] }}</dd>
        </div>
    @endforeach
</dl>
