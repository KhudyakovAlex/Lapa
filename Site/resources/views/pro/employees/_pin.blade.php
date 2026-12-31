@if ($employee->exists && Route::has('pro.map'))
    <button type="button" class="btn service-action warehouse-focus" data-show-employee="{{ $employee->id }}"
        title="Показать на карте" aria-label="Показать на карте — {{ $employee->title }}">
        <i data-lucide="map-pin"></i>
    </button>
@endif
