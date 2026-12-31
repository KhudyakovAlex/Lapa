@extends('pro.layout')
@section('title', ($order->exists ? 'Заказ №'.$order->id : 'Новый заказ').' — Lapa Pro')
@section('content')
    <h1 class="warehouse-title">
        @include('pro.orders._pin')
        {{ $order->exists ? 'Заказ №'.$order->id : 'Новый заказ' }}
        @if ($order->exists)
            <a href="{{ $order->phoneLink() }}">{{ $order->phone }}</a>
        @endif
    </h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    @if ($order->exists && $order->latitude === null)<p class="hint">Уточнить точку на карте</p>@endif
    @if ($canEdit)
        <form class="stock" method="post" data-order-form="{{ $order->id }}" action="{{ $order->exists ? route('pro.orders.update', $order) : route('pro.orders.store') }}">
            @csrf
            @if ($order->exists)
                @method('put')
                <input type="hidden" name="revision" value="{{ old('revision',$order->revision) }}">
            @endif
            <div class="two-col">
                <label class="field">Вид заказа
                    <select name="kind" required>
                        @foreach (\App\Models\Order::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected(old('kind', $order->kind) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">Путь клиента
                    <select name="customer_path" required>
                        <option value="">Выберите вариант</option>
                        @foreach (\App\Models\Order::PATHS as $key => $label)
                            <option value="{{ $key }}" @selected(old('customer_path', $order->customer_path) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">Состав заказа и работы
                <textarea name="description" rows="3" maxlength="3000">{{ old('description', $order->description) }}</textarea>
            </label>
            <div class="two-col">
                <fieldset data-works data-defaults="{{ json_encode($order::DEFAULT_WORKS) }}">
                    <legend>Необходимые работы</legend>
                    @foreach ($order::WORKS as $key => [$title,$type])
                        <label><input name="works[]" type="checkbox" value="{{ $key }}" data-level="{{ \App\Models\Employee::LEVELS[$type] }}" data-worker="{{ \App\Models\Employee::TYPES[$type] }}" @checked(in_array($key,old('works',$order->works ?? $order::DEFAULT_WORKS[$order->customer_path] ?? [])))> {{ $title }}</label><br>
                    @endforeach
                    <p class="hint">Минимальный уровень · <strong data-minimum></strong></p>
                </fieldset>
                <label class="field">Исполнитель
                    @if ($order->employee_id && !$employees->contains('id',$order->employee_id))
                        <span class="errors">Исполнитель потерял доступ. Переназначьте заказ.</span>
                    @endif
                    <select name="employee_id">
                        <option value="">Не назначен</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" data-level="{{ \App\Models\Employee::LEVELS[$employee->type] }}" @selected(old('employee_id', $order->employee_id) == $employee->id)>{{ $employee->title }} · {{ \App\Models\Employee::TYPES[$employee->type] }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="two-col">
                <label class="field">Статус
                    <select name="status" required>
                        @foreach (\App\Models\Order::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $order->status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">Телефон клиента
                    <input type="tel" name="phone" required maxlength="32" autocomplete="off" placeholder="+7 (___) ___-__-__" value="{{ old('phone', $order->phone) }}">
                </label>
            </div>
            <x-map-location kind="order" label="Адрес выезда" placement-label="Указать адрес заказа на карте" :record="$order" :can-edit="$canEdit" :allow-manual="true" />
            <label class="field" data-delivery>Адрес доставки, если отличается
                <input type="text" name="delivery_address" maxlength="500" value="{{ old('delivery_address', $order->delivery_address) }}">
            </label>
            <div class="two-col">
                @foreach (['visit_from'=>'Начало выезда, МСК','visit_to'=>'Окончание, МСК'] as $name=>$label)
                    <label class="field">{{ $label }}<input type="datetime-local" name="{{ $name }}" value="{{ old($name,$order->$name?->format('Y-m-d\\TH:i')) }}"></label>
                @endforeach
            </div>
            @if ($kits && !$order->handover)
                <label class="field" data-physical-kit>Комплект для резерва
                    <select name="kit_id"><option value="">Не выбран</option>
                        @foreach ($kits as $kit)
                            <option value="{{ $kit->id }}" @selected(old('kit_id',$order->kit_id)==$kit->id)>№{{ $kit->id }} · {{ $kit->title }} · {{ $kit->hub->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label data-handover><input type="checkbox" name="handover" value="1"> Подтверждаю передачу комплекта при завершении</label>
            @endif
            <label class="field">Причина переноса, отмены или исправления
                <input name="reason" maxlength="1000" value="{{ old('reason') }}">
            </label>
            <button class="btn btn-primary">{{ $order->exists ? 'Сохранить' : 'Создать заказ' }}</button>
        </form>
    @else
        <p><strong>{{ \App\Models\Order::STATUSES[$order->status] }}</strong> · {{ \App\Models\Order::KINDS[$order->kind] }} · {{ \App\Models\Order::PATHS[$order->customer_path] }}</p>
        <p>{{ $order->description }}</p>
        <p>{{ collect($order->works ?? [])->map(fn ($key)=>$order::WORKS[$key][0])->join(', ') }}</p>
        @if ($order->visit_from)<p>Визит · {{ $order->visit_from->format('d.m.Y H:i') }} – {{ $order->visit_to->format('d.m.Y H:i') }} МСК</p>@endif
        <p><strong>Адрес выезда</strong><br>{{ $order->address }}</p>
        @foreach (['entrance' => 'Подъезд', 'floor' => 'Этаж', 'intercom' => 'Домофон', 'address_note' => 'Как найти вход'] as $field => $label)
            @if (isset($order->address_details[$field]))<p>{{ $label }} · {{ $order->address_details[$field] }}</p>@endif
        @endforeach
        @if ($order->delivery_address)<p><strong>Адрес доставки</strong><br>{{ $order->delivery_address }}</p>@endif
        <p>Минимальный уровень · {{ \App\Models\Employee::TYPES[$order->required_type] }}</p>
        <p>Исполнитель · {{ $order->employee?->title ?? 'Не назначен' }}</p>
        @if ($order->nextStatus() && $order->employee_id && auth()->user()->hasPermission('orders', 'update'))
            <form method="post" action="{{ route('pro.orders.advance', $order) }}">
                @csrf
                @method('put')
                <input type="hidden" name="revision" value="{{ $order->revision }}">
                @if ($order->kind==='kit' && $order->status==='in_progress')
                    <label><input type="checkbox" name="handover" required value="1"> Подтверждаю передачу комплекта №{{ $order->kit_id ?? '—' }}</label>
                @endif
                <input type="hidden" name="status" value="{{ $order->nextStatus() }}">
                <button class="btn btn-primary">{{ $order->status === 'new' ? 'Взять в работу' : 'Завершить заказ' }}</button>
            </form>
        @endif
    @endif
    @if ($order->status==='in_progress' && auth()->user()->hasPermission('orders','update'))
        <form method="post" action="{{ route('pro.orders.advance',$order) }}">
            @csrf @method('put')
            <input type="hidden" name="revision" value="{{ $order->revision }}">
            <input type="hidden" name="status" value="attempt">
            <label class="field">Причина неудачного выезда<input name="reason" required maxlength="1000"></label>
            <button class="btn">Записать попытку и вернуть на согласование</button>
        </form>
    @endif
    @if ($order->reserved_hub_id && !$order->handover)<p>Резерв · комплект №{{ $order->kit_id }}, хаб №{{ $order->reserved_hub_id }}</p>@endif
    @if ($order->handover)
        <p>Передан комплект №{{ $order->kit_id }} · хаб №{{ $order->handover['hub'] }} · {{ $order->handover['date'] }} МСК · {{ $order->handover['actor'] }}</p>
        @foreach (['parts'=>'Детали','units'=>'Устройства'] as $key=>$label)
            <p>{{ $label }} · {{ collect($order->handover[$key])->map(fn ($id)=>\App\Models\DeviceInstance::number($id))->join(', ') ?: '—' }}</p>
        @endforeach
        @if ($order->returned_at)
            <p>Возврат принят</p>
        @elseif ($canEdit && isset($warehouses))
            <form method="post" action="{{ route('pro.orders.receive',$order) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $order->revision }}">
                @include('pro.warehouses._select',['required'=>true])
                <button class="btn">Принять весь комплект от клиента</button>
            </form>
        @endif
    @endif
    @include('pro._history',['record'=>$order])
@endsection
