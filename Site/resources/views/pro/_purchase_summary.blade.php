<div class="purchase-totals">
    <div>Ожидается<strong>{{ $overview['expected'] }} шт.</strong></div>
    <div>В пути<strong>{{ $overview['transit'] }} шт. · <span class="nowrap">{{ number_format($overview['kopecks'] / 100, 2, ',', ' ') }} ₽</span></strong></div>
    <div>К выдаче<strong>{{ array_sum(array_column($overview['pickup'], 'units')) }} шт.</strong></div>
    <div>Принято<strong>{{ $overview['received'] }} шт.</strong></div>
</div>
@if ($overview['unregistered'])
    <p class="hint">Без экземпляров — {{ $overview['unregistered'] }} поз. В итоги пока не входят.</p>
@endif
@if ($overview['differences']->isNotEmpty())
    <h2>Проверить расхождения · {{ $overview['differences']->count() }}</h2>
    @foreach ($overview['differences'] as $id => $messages)
        <p><a href="{{ route('pro.marketplaces.purchase', $id) }}">Закупка №{{ $id }}</a> · {{ implode(' ', $messages) }}</p>
    @endforeach
@endif
@if ($overview['pickup'])
    <h2>Пора забирать</h2>
    @foreach ($overview['pickup'] as $row)
        <div class="pickup-row">
            <a href="{{ route('pro.marketplaces.purchase', $row->id) }}">№{{ $row->id }} · {{ $row->title }} · {{ $row->units }} шт.{{ $row->archived_at ? ' · В архиве' : '' }}</a>
            <span>{{ $shops[$row->shop][0] }} · {{ $row->account_name }}</span>
            <a href="{{ $shops[$row->shop][1] }}" target="_blank" rel="noreferrer">{{ $row->pickup_place ?: 'Уточнить ПВЗ в заказах' }} ↗</a>
        </div>
    @endforeach
@endif
