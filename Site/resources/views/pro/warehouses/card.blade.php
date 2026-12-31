@extends('pro.layout')
@section('title', ($warehouse->title ?? 'Новый склад').' — Lapa Pro')
@section('content')
    @php $canEdit = auth()->user()->hasPermission('warehouses', 'update'); @endphp
    <h1 class="warehouse-title">
        @include('pro.warehouses._pin')
        {{ $warehouse->title ?? 'Новый склад' }}
    </h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    <form method="post" data-warehouse-form="{{ $warehouse->id }}" action="{{ $warehouse->exists ? route('pro.warehouses.update', $warehouse) : route('pro.warehouses.store') }}">
        @csrf
        @if ($warehouse->exists) @method('put') @endif
        <fieldset @disabled(! $canEdit)>
            <label class="field">Название
                <input type="text" name="title" maxlength="255" required value="{{ old('title', $warehouse->title) }}">
            </label>
            <x-map-location kind="warehouse" label="Адрес склада" placement-label="Указать место склада на карте" :record="$warehouse" :can-edit="$canEdit" />
            @if ($canEdit)
                <button class="btn btn-primary">{{ $warehouse->exists ? 'Сохранить' : 'Добавить склад' }}</button>
            @endif
        </fieldset>
    </form>
    @if ($warehouse->relationLoaded('hubs'))
        <h2 class="stock-history">Хабы ({{ $warehouse->hubs->count() }})</h2>
        @foreach ($warehouse->hubs as $hub)
            <p><a data-open-panel="hub" href="{{ route('pro.hubs.show', $hub) }}">{{ $hub->title }}</a>
                · {{ $hub->hubModel?->title ?? 'Модель не указана' }} {{ $hub->serial }}</p>
        @endforeach
    @endif
    @if ($warehouse->relationLoaded('instances'))
        @foreach (['Устройства', 'Комплектующие хабов'] as $isPart => $heading)
            @php $units = $warehouse->instances->filter(fn ($unit) => (bool) $unit->model->category->hub_part_key === (bool) $isPart); @endphp
            <h2 class="stock-history">{{ $heading }} ({{ $units->count() }})</h2>
            @foreach ($units as $unit)
                <p><a data-open-panel="instance" href="{{ route('pro.instances.show', $unit) }}">{{ $unit::number($unit->id) }}</a>
                    · {{ $unit->model->title }} · {{ $unit->hubs->isEmpty() ? $unit::STAGES[$unit->status] : 'В хабе' }}
                    @if ($unit->hubs->isNotEmpty() && $warehouse->relationLoaded('hubs'))
                        <a data-open-panel="hub" href="{{ route('pro.hubs.show', $unit->hubs->first()) }}">{{ $unit->hubs->first()->title }}</a>
                    @endif
                </p>
            @endforeach
        @endforeach
    @endif
@endsection
