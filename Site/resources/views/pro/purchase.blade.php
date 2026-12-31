@extends('pro.layout')
@section('title', 'Закупка — Lapa Pro')
@section('content')
    <div class="marketplaces purchase" data-purchase="{{ $purchase->id }}">
        <a href="{{ route('pro.marketplaces.index') }}">← Мои маркетплейсы</a>
        <h1>Закупка №{{ $purchase->id }} · {{ $purchase->model->displayTitle() }}</h1>
        <p hidden data-stage-notice data-result="warning">Данные закупки изменились. <a href="{{ route('pro.marketplaces.purchase', $purchase) }}">Обновить закупку</a></p>
        <div>{{ $purchase->title }}</div>
        <p class="hint">
            {{ $purchase->shopLabel() }} · {{ $purchase->account_name }}
            @if ($purchase->order_number) · № {{ $purchase->order_number }} @endif
            @if ($purchase->seller) · {{ $purchase->seller }} @endif
            @if ($purchase->product_id) · Арт. {{ $purchase->product_id }} @endif
            @if ($purchase->variant) · Вариант {{ $purchase->variant }} @endif
            @if ($purchase->status) · При импорте — {{ $purchase->status }} @endif
        </p>
        @include('pro._order_link')
        <p>На площадке — <strong data-observed="{{ $purchase->id }}">{{ $purchase->observed_status ?? $purchase->status ?? 'нет данных' }}</strong></p>
        @if ($canEditPickup)
            <form method="post" class="market-row" action="{{ route('pro.marketplaces.pickup', $purchase) }}">
                @csrf
                <label for="pickup-place">Место получения</label>
                <input id="pickup-place" type="text" name="pickup_place" maxlength="120" placeholder="Например, ПВЗ у дома"
                       value="{{ old('pickup_place', $purchase->pickup_place) }}">
                <button class="btn">Сохранить</button>
            </form>
        @elseif ($purchase->pickup_place)
            <p>Место получения — {{ $purchase->pickup_place }}</p>
        @endif
        @if ($events->isNotEmpty())
            <details>
                <summary>Последние изменения на площадке</summary>
                @foreach ($events as $event)
                    <p class="hint">{{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone('Europe/Moscow')->format('d.m.Y H:i') }} МСК · {{ $event->previous_status ?? 'нет данных' }} → {{ $event->status }}</p>
                @endforeach
            </details>
        @endif
        @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
        @if ($canUpdate)
            <details>
                <summary>{{ $purchase->units_per_pack ? 'Корректировка партии' : 'Исправить позицию' }}</summary>
                <form method="post" action="{{ route('pro.marketplaces.correct',$purchase) }}">
                    @csrf
                    <input type="hidden" name="review_revision" value="{{ $purchase->review_revision }}">
                    <label class="field">Модель
                        <select name="device_model_id" required>
                            @foreach ($models as $model)
                                <option value="{{ $model->id }}" @selected($purchase->device_model_id===$model->id)>№{{ $model->id }} · {{ $model->displayTitle() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">Упаковок<input name="quantity" type="number" min="1" max="10000" required value="{{ $purchase->quantity }}"></label>
                    @if ($purchase->units_per_pack)
                        <label class="field">Штук в упаковке<input name="units_per_pack" type="number" min="1" max="10000" required value="{{ $purchase->units_per_pack }}"></label>
                        <p class="hint">Общая сумма сохранится. Недостающие номера будут созданы, лишние ожидаемые с конца партии отменены. Автосоздание повторов отключится.</p>
                    @endif
                    <label class="field">Причина исправления<input name="reason" required maxlength="1000"></label>
                    <button class="btn">Подтвердить исправление</button>
                </form>
            </details>
        @endif
        @include('pro._history',['record'=>$purchase])
        @if (!$purchase->units_per_pack)
            <h2>Заказано упаковок — {{ $purchase->quantity }}</h2>
            @if ($canUpdate)
                <form method="post" action="{{ route('pro.marketplaces.units', $purchase) }}" data-register="{{ $purchase->quantity }}">
                    @csrf
                    <div class="two-col">
                        <label class="field">Устройств в упаковке
                            <input name="units_per_pack" type="number" min="1" max="{{ intdiv($purchase::MAX_UNITS, $purchase->quantity) }}" required value="{{ old('units_per_pack', $rule && !$rule['conflict'] ? $rule['units_per_pack'] : 1) }}">
                        </label>
                        <label class="field">Сумма за всю позицию, ₽
                            <input name="amount" type="text" inputmode="decimal" pattern="[0-9]{1,10}([.,][0-9]{1,2})?" required value="{{ old('amount', $purchase->suggestedAmount()) }}">
                        </label>
                        <label class="field">Дата заказа
                            <input name="occurred_on" type="date" required max="{{ $today }}" value="{{ old('occurred_on', $today) }}">
                        </label>
                    </div>
                    @if ($rule && !$rule['conflict']) <p>По прошлой закупке — {{ $rule['units_per_pack'] }} шт. в упаковке.</p> @endif
                    <p class="hint">Сверьте сумму с оплатой и проверьте комплектность. Сотрудники склада увидят поставщика, стоимость и внутренний номер закупки.</p>
                    <p><strong data-estimate aria-live="polite"></strong></p>
                    <button class="btn btn-primary">Создать экземпляры</button>
                </form>
            @else
                <p class="hint">Для создания партии нужен доступ на изменение маркетплейсов и экземпляров.</p>
            @endif
        @else
            <h2>{{ $purchase->quantity }} уп. × {{ $purchase->units_per_pack }} шт. = {{ $purchase->quantity * $purchase->units_per_pack }} шт. · {{ number_format($purchase->confirmed_amount, 2, ',', ' ') }} ₽</h2>
            @include('pro._purchase_review')
            @if ($canUpdate)
                <div class="market-row" data-receipt>
                    <label>Сканер приёмки
                        <input type="text" data-scan placeholder="LAPA-XXXXXXXX" autocomplete="off" spellcheck="false">
                    </label>
                    <button class="btn" type="button" data-scan-add>Отметить</button>
                    <button class="btn" type="button" data-camera>Камера</button>
                    <button class="btn" type="button" data-photo>Фото QR</button>
                    <input type="file" accept="image/*" capture="environment" data-qr-photo hidden>
                    <video data-viewfinder muted playsinline hidden aria-label="Считывание QR с камеры"></video>
                    <span class="hint" role="status">Введите номер и нажмите Enter. Приёмка подтверждается отдельно.</span>
                </div>
            @endif
            <form method="post" action="{{ route('pro.marketplaces.movement', $purchase) }}" data-movement>
                @csrf
                <input type="hidden" name="page" value="{{ $instances->currentPage() }}">
                <div class="market-row">
                    <label><input type="checkbox" data-mark-page> Все на странице</label>
                    <button class="btn" type="button" data-labels disabled>Печать QR</button>
                    <span class="hint" data-picked></span>
                </div>
                <div class="purchase-units">
                    <table>
                        <thead><tr><th></th><th>Номер Lapa</th><th>Уп.</th><th>Этап</th><th>Где находится</th><th>Трек</th><th>Закупка</th></tr></thead>
                        <tbody>
                            @foreach ($instances as $item)
                                @php $number = $item::number($item->id); @endphp
                                <tr data-stage="{{ $item->status }}">
                                    <td><input type="checkbox" name="units[{{ $item->id }}]" value="{{ $item->revision }}" data-number="{{ $number }}" aria-label="Выбрать {{ $number }}"></td>
                                    <td><a data-open-panel="instance" href="{{ route('pro.instances.show', $item) }}">{{ $number }}</a></td>
                                    <td>{{ intdiv($item->purchase_unit - 1, $purchase->units_per_pack) + 1 }}</td>
                                    <td>{{ $item::STAGES[$item->status] }}</td>
                                    <td>{{ collect([isset($warehouses) ? $item->warehouse?->title : null, $item->location])->filter()->join(' · ') ?: '—' }}</td>
                                    <td>{{ $item->tracking ?? '—' }}</td>
                                    <td>{{ number_format($item->unit_cost, 2, ',', ' ') }} ₽</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @include('pro._purchase_pages', ['pages' => $instances])
                @if ($canUpdate)
                    <div class="two-col">
                        <label class="field">Для выбранных экземпляров
                            <select required name="status">
                                <option value="">Выберите действие</option>
                                <option value="incoming">В пути на склад</option>
                                <option value="stored">Принять на склад</option>
                                <option value="cancelled">Отменить до приёмки</option>
                                <option value="supplier_return">Вернуть поставщику</option>
                            </select>
                        </label>
                        <label class="field">Дата события
                            <input name="occurred_on" type="date" required max="{{ $today }}" value="{{ old('occurred_on', $today) }}">
                        </label>
                    </div>
                    <div class="two-col">
                        @include('pro.warehouses._select', ['label' => 'Склад при приёмке', 'required' => true])
                        <label class="field">Местонахождение
                            <input name="location" type="text" maxlength="255" placeholder="Без изменений" value="{{ old('location') }}">
                        </label>
                        <label class="field">Трек-номер отправления
                            <input name="tracking" type="text" maxlength="255" placeholder="Без изменений" value="{{ old('tracking') }}">
                        </label>
                    </div>
                    <button class="btn btn-primary" data-apply disabled>Применить</button>
                @endif
            </form>
        @endif
    </div>
@endsection
