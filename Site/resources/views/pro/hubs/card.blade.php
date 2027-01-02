@extends('pro.layout')
@section('title', ($hub->title ?? 'Новый хаб').' — Lapa Pro')
@section('content')
    @php $canEdit = auth()->user()->hasPermission('hubs', 'update'); @endphp
    <h1>{{ $hub->title ?? 'Новый хаб' }}</h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    <form method="post" action="{{ $hub->exists ? route('pro.hubs.update', $hub) : route('pro.hubs.store') }}">
        @csrf
        @if ($hub->exists) @method('put') @endif
        <fieldset @disabled(! $canEdit)>
            <label class="field">Название
                <input type="text" name="title" maxlength="255" required value="{{ old('title', $hub->title) }}">
            </label>
            <label class="field">Серийный номер
                <input type="text" name="serial" maxlength="255" value="{{ old('serial', $hub->serial) }}">
            </label>
            @foreach ([
                'hub_model_id' => ['Модель хаба', $hubModels],
                'firmware_version_id' => ['Версия прошивки', $firmwareVersions],
            ] as $field => [$label, $versions])
                <label class="field">{{ $label }}
                    <select name="{{ $field }}">
                        <option value="">Не указана</option>
                        @foreach ($versions as $version)
                            <option value="{{ $version->id }}" @selected((string) old($field, $hub->$field) === (string) $version->id)>{{ $version->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label class="field">Состояние
                @if ($hub->exists && $canEdit && $hub->status !== 'retired')
                    <select name="status" data-hub-status="{{ implode(' ', $hub::STORAGE_STATUSES) }}">
                        @foreach ($hub->availableStatuses() as $value => $title)
                            <option value="{{ $value }}" @selected($hub->status === $value)>{{ $title }}</option>
                        @endforeach
                    </select>
                @else
                    <span class="badge">{{ $hub::STATUSES[$hub->status] }}</span>
                @endif
            </label>
            @if ($canEdit && $hub->exists && $hub->status === 'assembly')
                <p class="hint">После установки всех деталей и прошивки проверьте работу хаба, затем выберите «Готов» и сохраните.</p>
            @endif
            @include('pro.warehouses._select', ['warehouseId' => $hub->warehouse_id, 'required' => in_array($hub->status, $hub::STORAGE_STATUSES, true)])
            @if ($canEdit && isset($warehouses) && $hub->relationLoaded('parts') && $hub->parts->isNotEmpty())
                <p class="hint">Детали закреплены за хабом до снятия. Для смены склада используйте отправку и приёмку.</p>
            @endif
            <label class="field">Комментарий
                <textarea name="notes" rows="3" maxlength="5000">{{ old('notes', $hub->notes) }}</textarea>
            </label>
            @if ($canEdit)
                <button class="btn btn-primary">{{ $hub->exists ? 'Сохранить' : 'Добавить хаб' }}</button>
            @endif
        </fieldset>
    </form>
    @if ($hub->relationLoaded('parts'))
        @php
            $slots = $hub->hubModel?->slots ?? collect();
            $installed = $hub->parts->whereNotNull('pivot.hub_model_slot_id')->keyBy('pivot.hub_model_slot_id');
        @endphp
        <h2 class="stock-history">Комплектующие хаба</h2>
        @if (! $hub->hubModel)
            <p class="hint">Выберите модель хаба и сохраните карточку.</p>
        @else
            <p>
                @if (auth()->user()->hasPanel('hub-models') && auth()->user()->hasPermission('hub-models', 'read'))
                    <a data-open-panel="hub-model" href="{{ route('pro.hub-models.show', $hub->hubModel) }}">{{ $hub->hubModel->title }}</a>
                @else
                    {{ $hub->hubModel->title }}
                @endif
                @if ($slots->isEmpty())
                    · Состав не задан
                @else
                    · Установлено {{ $installed->count() }} из {{ $slots->count() }}
                @endif
            </p>
        @endif
        @foreach ($slots as $slot)
            <div class="field hub-slot">
                <strong>{{ $loop->iteration }}. {{ $slot->partModel->category->title }}</strong>
                @php($part = $installed->get($slot->id))
                <p>
                    {{ ($part?->model ?? $slot->partModel)->displayTitle() }}
                    @unless ($part)
                        @foreach ($slot->alternatives as $alternative)
                            · или {{ $alternative->displayTitle() }}
                        @endforeach
                    @endunless
                </p>
                @if ($part)
                    @include('pro.hubs._installed')
                @elseif (! $canEdit || $hub->status === 'retired')
                    <span class="hint">Не установлено</span>
                @elseif (($choices = $available->whereIn('device_model_id', $slot->allowedIds()))->isNotEmpty())
                    <form method="post" action="{{ route('pro.hubs.parts.store', $hub) }}">
                        @csrf
                        <input type="hidden" name="hub_model_slot_id" value="{{ $slot->id }}">
                        <select name="device_instance_id" required aria-label="Экземпляр для позиции {{ $loop->iteration }}">
                            <option value="">Выберите со склада</option>
                            @foreach ($choices as $choice)
                                <option value="{{ $choice->id }}">{{ $choice::number($choice->id) }}{{ $choice->serial ? ' · '.$choice->serial : '' }}{{ $slot->alternatives->isNotEmpty() ? ' · '.$choice->model->title : '' }}</option>
                            @endforeach
                        </select>
                        <button class="btn">Установить</button>
                    </form>
                @else
                    <span class="hint">Нет свободных экземпляров на складе</span>
                @endif
            </div>
        @endforeach
        @foreach ($hub->parts->whereNull('pivot.hub_model_slot_id') as $part)
            <div class="field hub-slot">
                <p>Без позиции · {{ $part->model->title }}</p>
                @include('pro.hubs._installed')
            </div>
        @endforeach
    @endif
    @isset($kits)
        <h2 class="stock-history">Комплекты хаба</h2>
        @forelse ($kits as $kit)
            <p><a data-open-panel="kit" href="{{ route('pro.kits.show', $kit) }}">{{ $kit->title }}</a></p>
        @empty
            <p class="hint">У хаба пока нет комплектов.</p>
        @endforelse
    @endisset
    @if ($hub->exists)
        @include('pro.warehouses._transfer',['item'=>$hub,'stages'=>$hub::STORAGE_STATUSES,'url'=>route('pro.hubs.update',$hub)])
        @include('pro._history',['record'=>$hub])
    @endif
@endsection
