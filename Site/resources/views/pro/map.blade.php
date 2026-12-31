@extends('pro.layout')

@section('title', 'Карта — Lapa Pro')

@section('content')
    @include('pro._map')
    @php
        $actor = auth()->user();
        $orders = \App\Models\Order::visibleTo($actor)
            ? \App\Models\Order::accessibleTo($actor)->whereNotNull('latitude')->whereNotNull('longitude')
                ->orderBy('id')->get(['id', 'kind', 'status', 'latitude', 'longitude']) : null;
        $warehouses = \App\Models\Warehouse::visibleTo($actor)
            ? \App\Models\Warehouse::orderBy('id')->get(['id', 'title', 'address', 'latitude', 'longitude']) : null;
        $employees = \App\Models\Employee::visibleTo($actor)
            ? \App\Models\Employee::orderBy('id')->get(['id', 'title', 'type', 'latitude', 'longitude']) : null;
        $types = ['courier' => 'Курьеры', 'electrician' => 'Электрики', 'engineer' => 'Инженеры умного дома'];
    @endphp
    @if ($warehouses || $employees || $orders)
        <div class="map-layers" role="group" aria-label="Слои карты">
            @if ($orders)
                <label data-pin-type="order">
                    <input type="checkbox" data-order-layer checked value="order">
                    Заказы
                </label>
                <label data-pin-type="order-history">
                    <input type="checkbox" data-order-layer value="order-history">
                    История заказов
                </label>
            @endif
            @if ($warehouses)
                <label data-pin-type="warehouse">
                    <input type="checkbox" data-warehouse-layer checked value="warehouse">
                    Склады
                </label>
            @endif
            @if ($employees)
                @foreach ($types as $type => $label)
                    <label data-pin-type="{{ $type }}">
                        <input type="checkbox" data-employee-layer checked value="{{ $type }}">
                        {{ $label }}
                    </label>
                @endforeach
            @endif
        </div>
    @endif
    @if ($warehouses)
        <template data-warehouse-pins>
            @foreach ($warehouses as $warehouse)
                <a class="object-pin" data-pin-type="warehouse" data-open-panel="warehouse" href="{{ route('pro.warehouses.show', $warehouse) }}"
                    data-warehouse-id="{{ $warehouse->id }}" data-lat="{{ $warehouse->latitude }}" data-lon="{{ $warehouse->longitude }}"
                    aria-label="Склад №{{ $warehouse->id }} — {{ $warehouse->title }}"
                    title="{{ $warehouse->title }} · {{ $warehouse->address }}">{{ $warehouse->id }}</a>
            @endforeach
        </template>
    @endif
    @if ($orders)
        <template data-order-pins>
            @foreach ($orders as $order)
                <a class="object-pin" data-pin-type="{{ in_array($order->status,['completed','cancelled'],true) ? 'order-history' : 'order' }}" data-open-panel="order" href="{{ route('pro.orders.show', $order) }}"
                    data-order-id="{{ $order->id }}" data-lat="{{ $order->latitude }}" data-lon="{{ $order->longitude }}"
                    aria-label="Заказ №{{ $order->id }}"
                    title="Заказ №{{ $order->id }} · {{ \App\Models\Order::KINDS[$order->kind] }} · {{ \App\Models\Order::STATUSES[$order->status] }}">{{ $order->id }}</a>
            @endforeach
        </template>
    @endif
    @if ($employees)
        <template data-employee-pins>
            @foreach ($employees as $employee)
                <a class="object-pin" data-pin-type="{{ $employee->type }}" data-open-panel="employee" href="{{ route('pro.employees.show', $employee) }}"
                    data-employee-id="{{ $employee->id }}" data-lat="{{ $employee->latitude }}" data-lon="{{ $employee->longitude }}"
                    aria-label="{{ \App\Models\Employee::TYPES[$employee->type] }} №{{ $employee->id }} — {{ $employee->title }}"
                    title="{{ $employee->title }} · {{ \App\Models\Employee::TYPES[$employee->type] }}">{{ $employee->id }}</a>
            @endforeach
        </template>
    @endif
@endsection
