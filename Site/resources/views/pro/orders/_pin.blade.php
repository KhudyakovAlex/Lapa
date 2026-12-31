@if ($order->exists && $order->latitude !== null && Route::has('pro.map'))
    <button type="button" class="btn service-action warehouse-focus" data-show-order="{{ $order->id }}"
        title="Показать на карте" aria-label="Показать на карте заказ №{{ $order->id }}">
        <i data-lucide="map-pin"></i>
    </button>
@endif
