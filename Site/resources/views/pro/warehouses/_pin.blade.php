@if ($warehouse->exists && Route::has('pro.map'))
    <button type="button" class="btn service-action warehouse-focus" data-show-warehouse="{{ $warehouse->id }}"
        title="Показать на карте" aria-label="Показать на карте — {{ $warehouse->title }}">
        <i data-lucide="map-pin"></i>
    </button>
@endif
