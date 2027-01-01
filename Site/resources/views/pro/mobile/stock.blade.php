@extends('pro.layout')
@section('content')
    <div class="section-title">
        <h1>Экземпляры <small data-count>{{ $instances->count() }}</small></h1>
        @if (auth()->user()->hasPermission('instances', 'update'))
            <a class="btn" href="#/pro/instances/create"><i data-lucide="plus"></i>Добавить</a>
        @endif
    </div>
    <div class="filters">
        <label class="search"><i data-lucide="search"></i><input type="search" aria-label="Поиск экземпляра" placeholder="Номер, модель или заказ"></label>
        <div class="filter-row">
            <select name="stage" aria-label="Этап">
                <option value="">Все этапы</option>
                @foreach (\App\Models\DeviceInstance::STAGES as $key => $stage)
                    <option value="{{ $key }}">{{ $stage }}</option>
                @endforeach
            </select>
            @isset($warehouses)
                <select name="warehouse" aria-label="Склад">
                    <option value="">Все склады</option><option value="none">Не указан</option>
                    @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->title }}</option>@endforeach
                </select>
            @endisset
        </div>
        <details @if($selected || request()->boolean('issues')) open @endif>
            <summary>Другие фильтры</summary>
            <select name="model" aria-label="Модель">
                <option value="">Все модели</option>
                @foreach ($models as $model)<option value="{{ $model->id }}">{{ $model->displayTitle() }}</option>@endforeach
            </select>
            <select name="purpose" aria-label="Назначение"><option value="">Все назначения</option><option value="device">Устройства</option><option value="part">Комплектующие хаба</option></select>
            <label><input type="checkbox" name="issues"> С проблемами</label>
        </details>
        <button class="clear" type="button" hidden>Сбросить фильтры</button>
    </div>
    <div class="list">
        @foreach ($instances as $item)
            @php
                $location = $item->hubs->first()?->title ?? collect([$item->warehouse?->title, $item->location])->filter()->join(' · ');
            @endphp
            <div data-entry="{{ $item->serial }} {{ $item->ieee }} {{ $item->tracking }} {{ $item->supplier }} {{ $item->purchase_order }} {{ $item->model->category->title }}"
                data-model="{{ $item->device_model_id }}" data-stage="{{ $item->status }}" data-issues="{{ (int) ($item->open_issues > 0) }}"
                data-purpose="{{ $item->model->category->hub_part_key ? 'part' : 'device' }}"
                @isset($warehouses) data-warehouse="{{ $item->warehouse_id ?? 'none' }}" @endisset>
                @include('pro.mobile.unit', ['photo' => $photoUrls->get($item->id)])
            </div>
        @endforeach
    </div>
    <p class="empty" hidden>Экземпляры не найдены.</p>
@endsection
