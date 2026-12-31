@if (count($purchases) || request()->integer('page') > 1)
    @php $canReadStock = auth()->user()->hasPanel('instances') && auth()->user()->hasPermission('instances', 'read'); @endphp
    <details open>
        <summary>Мои закупки</summary>
        @foreach ($purchases as $purchase)
            <div class="purchase-line">
                <strong>{{ $purchase->model }}{{ $purchase->archived_at ? ' · В архиве' : '' }} · {{ $purchase->quantity }} уп.</strong>
                @if ($purchase->automatic) · Автоучёт @endif
                @if ($purchase->trust_repeats && $purchase->marketplace_account_id) · Разрешены повторы @endif
                @if ($canReadStock)
                    <a class="btn" href="{{ route('pro.marketplaces.purchase', $purchase->id) }}">
                        Закупка №{{ $purchase->id }} · {{ $purchase->units_per_pack ? ($purchase->quantity * $purchase->units_per_pack).' шт.' : 'Без экземпляров' }}
                    </a>
                @endif
                <div>{{ $purchase->title }}</div>
                <div class="hint">
                    {{ app(\App\Services\MarketplaceDirectory::class)->label($purchase->shop, short: true) ?? $purchase->shop }} · {{ $purchase->account_name }}
                    @if (!$purchase->marketplace_account_id) (отключён) @endif
                    @if ($purchase->order_number) · № {{ $purchase->order_number }} @endif
                    @if ($purchase->product_id) · Арт. {{ $purchase->product_id }} @endif
                    @if ($purchase->variant) · Вариант {{ $purchase->variant }} @endif
                    @if (isset($purchase->amount)) · {{ $purchase->amount }} ₽
                    @elseif (isset($purchase->price)) · {{ $purchase->price }} ₽/уп. @endif
                    · На площадке — <span data-observed="{{ $purchase->id }}">{{ $purchase->observed_status ?? $purchase->status ?? 'нет данных' }}</span>
                </div>
            </div>
        @endforeach
        @if (count($purchases))
            @include('pro._purchase_pages', ['pages' => $purchases])
        @else
            <a href="{{ route('pro.marketplaces.index') }}">В начало списка</a>
        @endif
    </details>
@endif
