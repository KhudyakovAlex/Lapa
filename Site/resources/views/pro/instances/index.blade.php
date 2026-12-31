@extends('pro.layout')
@section('title', 'Экземпляры — Lapa Pro')
@section('content')
    @php $canOpenModel = auth()->user()->hasPanel('catalog') && auth()->user()->hasPermission('catalog', 'read'); @endphp
    <div class="stock" data-stock>
        <div class="models-head">
            <strong>Экземпляры <span class="hint" data-total>({{ $instances->count() }})</span></strong>
            <button type="button" class="btn service-action" title="Печать QR" aria-label="Печать QR" data-print-list="1" disabled><i data-lucide="printer"></i></button>
            <button type="button" class="btn service-action" title="Печать по две QR-этикетки" aria-label="Печать по две QR-этикетки" data-print-list="2" disabled><i data-lucide="printer"></i> ×2</button>
            @if (auth()->user()->hasPermission('instances', 'update'))
                <a class="btn btn-primary" data-open-panel="instance" data-new-instance href="{{ route('pro.instances.create') }}">+ экземпляры</a>
            @endif
        </div>
        <div class="stock-filters">
            <input type="search" data-search aria-label="Поиск экземпляра" placeholder="Номер, модель, заказ, серийный номер…">
            <select data-purpose-filter aria-label="Назначение">
                <option value="">Все назначения</option>
                <option value="device">Устройства</option>
                <option value="part">Комплектующие хаба</option>
            </select>
            @isset($warehouses)
                <select data-warehouse-filter aria-label="Склад">
                    <option value="">Все склады</option>
                    <option value="none">Склад не указан</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->title }}</option>
                    @endforeach
                </select>
            @endisset
            <select data-model-filter aria-label="Модель">
                <option value="">Все модели</option>
                @foreach ($models as $model)
                    <option value="{{ $model->id }}" @selected($model->id === $selected)>{{ $model->displayTitle() }} · №{{ $model->id }}</option>
                @endforeach
            </select>
            <select data-stage-filter aria-label="Этап">
                <option value="">Все этапы</option>
                <option value="installed">В хабе</option>
                @foreach (\App\Models\DeviceInstance::STAGES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <label><input type="checkbox" data-open-only> С проблемами</label>
        </div>
        <table>
            <thead><tr>
                <th><input type="checkbox" aria-label="Выбрать видимые для печати" data-all></th>
                <th scope="col" aria-label="Фото экземпляра"></th>
                <th data-sort="number">Номер Lapa</th><th data-sort="text">Модель</th>
                <th data-sort="text">Этап</th><th data-sort="text" title="Время регистрации по Москве, если запись сделана в день приёмки">Дата приёмки</th>
                <th data-sort="text">Где находится</th>
                <th data-sort="text">Заказ</th><th data-sort="number">Закупка</th>
                <th data-sort="number">Проблемы</th>
            </tr></thead>
            <tbody>
                @foreach ($instances as $item)
                    @php $number = $item::number($item->id); @endphp
                    <tr data-purpose="{{ $item->model->category->hub_part_key ? 'part' : 'device' }}" data-unit="{{ $item->id }}" data-kind="{{ $item->device_model_id }}" data-stage="{{ $item->hubs->isNotEmpty() ? 'installed' : $item->status }}"
                        @isset($warehouses) data-warehouse="{{ $item->warehouse_id ?? 'none' }}" @endisset
                        data-problems="{{ $item->open_issues }}" data-extra="{{ $item->model->category->title }} {{ $item->serial }} {{ $item->ieee }} {{ $item->tracking }} {{ $item->supplier }}">
                        <td><input type="checkbox" data-print-number="{{ $number }}" aria-label="Печатать {{ $number }}"></td>
                        <td>@if ($photoUrl = $photoUrls->get($item->id)) @include('pro._photo_thumbnail') @endif</td>
                        <td data-value="{{ $item->id }}"><a data-open-panel="instance" href="{{ route('pro.instances.show', $item) }}">{{ $number }}</a></td>
                        <td>
                            @if ($canOpenModel)
                                <a data-open-panel="model" href="{{ route('pro.catalog.models.index', ['model' => $item->device_model_id]) }}">{{ $item->model->displayTitle() }}</a>
                            @else
                                {{ $item->model->displayTitle() }}
                            @endif
                        </td>
                        <td><span class="badge">{{ $item->hubs->isNotEmpty() ? 'В хабе' : $item::STAGES[$item->status] }}</span></td>
                        <td data-value="{{ $item->firstReceipt?->formatOccurrence('Y-m-d', 'H:i:s') }}">{{ $item->firstReceipt?->formatOccurrence() ?? '—' }}</td>
                        <td>
                            @if (isset($warehouses) && $item->warehouse)
                                <a data-open-panel="warehouse" href="{{ route('pro.warehouses.show', $item->warehouse) }}">{{ $item->warehouse->title }}</a>
                            @endif
                            @if ($item->hubs->isNotEmpty())
                                Хаб · {{ $item->hubs->first()->title }}
                            @elseif ($item->location || ! isset($warehouses) || ! $item->warehouse)
                                {{ $item->location ?? '—' }}
                            @endif
                        </td>
                        <td>{{ $item->purchase_order ?? '—' }}</td>
                        <td data-value="{{ $item->unit_cost }}">{{ $item->unit_cost === null ? '—' : number_format($item->unit_cost, 2, ',', ' ').' ₽' }}</td>
                        <td><a data-open-panel="instance" href="{{ route('pro.instances.show', [$item, 'issues' => 1]) }}">{{ $item->open_issues }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="hint stock-empty" data-stock-empty @if ($instances->isNotEmpty()) hidden @endif>
            {{ $instances->isEmpty() ? 'Экземпляров пока нет. Создайте одну единицу или партию при заказе у поставщика.' : 'Нет экземпляров по выбранным условиям.' }}
        </p>
    </div>
@endsection
