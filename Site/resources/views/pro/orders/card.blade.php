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
            @if ($order->exists) @method('put') @endif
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
                <label class="field">Минимальный уровень
                    <select name="required_type" required>
                        <option value="">Выберите уровень</option>
                        @foreach (\App\Models\Employee::TYPES as $key => $label)
                            <option value="{{ $key }}" data-level="{{ \App\Models\Employee::LEVELS[$key] }}" @selected(old('required_type', $order->required_type) === $key)>{{ \App\Models\Employee::LEVELS[$key] }} · {{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">Исполнитель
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
            <label class="field">Адрес доставки, если отличается
                <input type="text" name="delivery_address" maxlength="500" value="{{ old('delivery_address', $order->delivery_address) }}">
            </label>
            <button class="btn btn-primary">{{ $order->exists ? 'Сохранить' : 'Создать заказ' }}</button>
        </form>
    @else
        <p><strong>{{ \App\Models\Order::STATUSES[$order->status] }}</strong> · {{ \App\Models\Order::KINDS[$order->kind] }} · {{ \App\Models\Order::PATHS[$order->customer_path] }}</p>
        <p>{{ $order->description }}</p>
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
                <input type="hidden" name="status" value="{{ $order->nextStatus() }}">
                <button class="btn btn-primary">{{ $order->status === 'new' ? 'Взять в работу' : 'Завершить заказ' }}</button>
            </form>
        @endif
    @endif
@endsection
