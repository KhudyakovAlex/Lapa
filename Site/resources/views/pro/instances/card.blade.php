@extends('pro.layout')
@section('title', 'Карточка экземпляра — Lapa Pro')
@section('content')
    @php
        $editing = $instance->exists;
        $canEdit = auth()->user()->hasPermission('instances', 'update');
        $number = $editing ? $instance::number($instance->id) : null;
    @endphp
    <div class="stock" data-unit-card="{{ $instance->id }}">
        @if ($editing)
            <div class="unit-summary">
                <div>
                    <h2>{{ $number }}</h2>
                    <p>{{ $instance->model->displayTitle() }}</p>
                    @if ($instance->model->category->hub_part_key)
                        <p>Комплектующие хаба · {{ $instance->model->category->title }}</p>
                    @endif
                    @if ($hub = $instance->hubs->first())
                        <p>Установлено в хабе
                            @if (auth()->user()->hasPanel('hubs') && auth()->user()->hasPermission('hubs', 'read'))
                                <a data-open-panel="hub" href="{{ route('pro.hubs.show', $hub) }}">{{ $hub->title }}</a>
                            @else
                                {{ $hub->title }}
                            @endif
                        </p>
                    @endif
                    <p>Поступление на склад · <strong>{{ $instance->firstReceipt?->formatOccurrence() ?? '—' }}</strong></p>
                    @if ($purchase)
                        <p><a data-open-panel="marketplaces" href="{{ route('pro.marketplaces.purchase', $instance->marketplace_purchase_id) }}">Открыть закупку №{{ $instance->marketplace_purchase_id }}</a></p>
                        @include('pro._order_link')
                    @endif
                    @if (auth()->user()->hasPanel('catalog') && auth()->user()->hasPermission('catalog', 'read'))
                        <a data-open-panel="model" href="{{ route('pro.catalog.models.index', ['model' => $instance->device_model_id]) }}">Модель и предложения</a>
                    @endif
                    <p><a data-open-panel="issues" href="{{ route('pro.instances.issues', $instance) }}">Проблемы экземпляра</a></p>
                </div>
                @if ($photoId)
                    <a target="_blank" rel="noopener" href="{{ route('pro.instances.photo', $photoId) }}">
                        <img class="unit-photo" src="{{ route('pro.instances.photo', $photoId) }}" alt="Фото {{ $instance::number($photoId) }}">
                    </a>
                @endif
                <button type="button" class="btn service-action qr-print" title="Печать QR" aria-label="Печать QR" data-qr="{{ $number }}"><i data-lucide="printer"></i></button>
            </div>
            <p class="hint">{{ $instance->photo ? 'Собственное фото' : ($photoId ? 'Фото от '.$instance::number($photoId) : 'Фотографии экземпляра пока нет') }}</p>
        @else
            <h2>Новый экземпляр или партия</h2>
        @endif
        @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
        <form method="post" enctype="multipart/form-data" action="{{ $editing ? route('pro.instances.update', $instance) : route('pro.instances.store') }}">
            @csrf
            <fieldset @disabled(! $canEdit)>
                @if ($editing)
                    @method('put')
                    <input type="hidden" name="revision" value="{{ old('revision', $instance->revision) }}">
                @else
                    <input type="hidden" name="batch_token" value="{{ old('batch_token', \Illuminate\Support\Str::uuid()) }}">
                    <label class="field">Модель
                        <select name="device_model_id" required>
                            <option value="">Выберите модель</option>
                            @foreach ($models as $model)
                                <option value="{{ $model->id }}" @selected(old('device_model_id', $selected) == $model->id)>{{ $model->displayTitle() }} · {{ $model->protocolLabel() }} · №{{ $model->id }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">Количество, шт.
                        <input name="quantity" type="number" min="1" max="500" required value="{{ old('quantity', 1) }}">
                    </label>
                    <p class="hint">В партии у каждого устройства свой QR. Серийные номера и адреса заполните по отдельности. Фото прикрепится к первому экземпляру.</p>
                @endif
                <div class="two-col">
                    <label class="field">Этап
                        @if ($editing && $instance->hubs->isNotEmpty())
                            <input type="hidden" name="status" value="{{ $instance->status }}">
                            <span class="badge">В хабе</span>
                        @else
                            <select name="status" required data-storage-stages="{{ implode(' ', \App\Models\DeviceInstance::STORAGE_STAGES) }}">
                                @foreach ($instance->availableStages() as $value => $title)
                                    <option value="{{ $value }}" @selected(old('status', $instance->status) === $value)>{{ $title }}</option>
                                @endforeach
                            </select>
                        @endif
                    </label>
                    @include('pro.warehouses._select', ['warehouseId' => $instance->warehouse_id, 'locked' => $editing && $instance->hubs->isNotEmpty()])
                    <label class="field">Дата события
                        <input name="occurred_on" type="date" required max="{{ $today }}" value="{{ old('occurred_on', $today) }}">
                    </label>
                </div>
                <div class="two-col">
                    @foreach (['location' => 'Местонахождение', 'tracking' => 'Трек-номер', 'supplier' => 'Поставщик', 'purchase_order' => 'Заказ поставщика', 'unit_cost' => 'Закупка за штуку, ₽', 'serial' => 'Серийный номер', 'ieee' => 'Zigbee IEEE · 16 знаков'] as $name => $title)
                        <label class="field">{{ $title }}
                            <input name="{{ $name }}" type="text" maxlength="255" value="{{ old($name, $instance->$name) }}"
                                   @readonly(($instance->marketplace_purchase_id && in_array($name, ['supplier', 'purchase_order', 'unit_cost'])) || ($instance->status==='mounted' && in_array($name,['location','tracking'])))>
                        </label>
                    @endforeach
                </div>
                @if ($canEdit)
                    @if ($editing && !$instance->marketplace_purchase_id)
                        <label class="field">Причина изменения цены, поставщика или заказа<input name="reason" maxlength="1000" value="{{ old('reason') }}"></label>
                    @endif
                    <label class="field">Фото экземпляра · JPG, PNG или WebP до 4 МБ
                        <input name="photo" type="file" accept="image/jpeg,image/png,image/webp">
                    </label>
                    @if ($instance->photo)
                        <label><input type="checkbox" name="reset_photo" value="1"> Удалить своё фото и использовать предыдущее при наличии</label>
                    @endif
                @endif
                <label class="field">Комментарий
                    <textarea rows="2" name="notes" maxlength="5000">{{ old('notes', $instance->notes) }}</textarea>
                </label>
                @if ($canEdit)
                    <button class="btn btn-primary">{{ $editing ? 'Сохранить' : 'Создать экземпляры' }}</button>
                @endif
            </fieldset>
        </form>
        @if ($editing)
            <h2 class="stock-history">История перемещений и этапов</h2>
            @foreach ($instance->events as $event)
                <p><strong>{{ \Illuminate\Support\Carbon::parse($event->occurred_on)->format('d.m.Y') }}</strong>
                    · {{ $instance::STAGES[$event->status] }}
                    @if (isset($warehouses) && $event->warehouse) · {{ $event->warehouse->title }} @endif
                    @if ($event->location) · {{ $event->location }} @endif
                    @if ($event->tracking) · {{ $event->tracking }} @endif
                    <span class="hint"> · {{ $event->actor }}</span>
                </p>
            @endforeach
        @endif
    </div>
    @if ($editing)
        @include('pro.warehouses._transfer',['item'=>$instance,'stages'=>$instance::STORAGE_STAGES,'url'=>route('pro.instances.update',$instance)])
        @if ($canEdit && isset($warehouses) && $instance->status==='retired')
            <form method="post" action="{{ route('pro.instances.update',$instance) }}">
                @csrf @method('put')
                <input type="hidden" name="restore" value="1">
                <input type="hidden" name="revision" value="{{ $instance->revision }}">
                @include('pro.warehouses._select',['required'=>true])
                <label class="field">Причина ошибочного списания<input name="reason" required maxlength="1000"></label>
                <button class="btn">Исправить списание</button>
            </form>
        @endif
        @include('pro._history',['record'=>$instance])
    @endif
@endsection
