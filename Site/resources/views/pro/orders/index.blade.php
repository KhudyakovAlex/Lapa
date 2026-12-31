@extends('pro.layout')
@section('title', 'Заказы — Lapa Pro')
@section('content')
    <div class="models-head">
        <strong>Заказы</strong>
        @if ($canEdit)
            <a class="btn btn-primary" data-open-panel="order" href="{{ route('pro.orders.create') }}">+ заказ</a>
        @endif
    </div>
    @if ($orders->isEmpty())
        <p class="hint">Доступных заказов пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="number">№</th>
                <th scope="col" data-sort="text">Статус</th>
                <th scope="col" data-sort="text">Заказ</th>
                <th scope="col" data-sort="text">Телефон</th>
                <th scope="col" data-sort="text">Адрес выезда</th>
                <th scope="col" data-sort="text">Мин. уровень</th>
                <th scope="col" data-sort="text">Исполнитель</th>
            </tr></thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td class="object-number" data-pin-type="order">
                            <div class="warehouse-title">
                                @include('pro.orders._pin')
                                <a data-open-panel="order" href="{{ route('pro.orders.show', $order) }}">{{ $order->id }}</a>
                            </div>
                        </td>
                        <td>{{ \App\Models\Order::STATUSES[$order->status] }}</td>
                        <td>{{ \App\Models\Order::KINDS[$order->kind] }}<br><span class="hint">{{ \App\Models\Order::PATHS[$order->customer_path] }}</span></td>
                        <td><a class="nowrap" href="{{ $order->phoneLink() }}">{{ $order->phone }}</a></td>
                        <td>{{ $order->address }}
                            @if ($order->visit_from)<br>{{ $order->visit_from->format('d.m.Y H:i') }} – {{ $order->visit_to->format('d.m.Y H:i') }} МСК @endif
                            @if ($order->latitude === null)<br><span class="hint">Уточнить точку</span>@endif</td>
                        <td>{{ \App\Models\Employee::TYPES[$order->required_type] }}</td>
                        <td>{{ $order->employee?->title ?? 'Не назначен' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
