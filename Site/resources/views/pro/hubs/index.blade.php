@extends('pro.layout')
@section('title', 'Хабы — Lapa Pro')
@section('content')
    <div class="models-head">
        <strong>Хабы</strong>
        @if (auth()->user()->hasPermission('hubs', 'update'))
            <a class="btn btn-primary" data-open-panel="hub" href="{{ route('pro.hubs.create') }}">+ хаб</a>
        @endif
    </div>
    @if ($hubs->isEmpty())
        <p class="hint">Хабов пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="text">Название</th>
                <th scope="col" data-sort="text">Состояние</th>
                <th scope="col" data-sort="text">Серийный номер</th>
                <th scope="col" data-sort="text">Модель хаба</th>
                <th scope="col" data-sort="text">Версия прошивки</th>
                @if ($showWarehouse) <th scope="col" data-sort="text">Склад</th> @endif
            </tr></thead>
            <tbody>
                @foreach ($hubs as $hub)
                    <tr>
                        <td><a data-open-panel="hub" href="{{ route('pro.hubs.show', $hub) }}">{{ $hub->title }}</a></td>
                        <td><span class="badge">{{ $hub->destination_id ? 'В пути между складами' : $hub::STATUSES[$hub->status] }}</span></td>
                        <td>{{ $hub->serial ?? '—' }}</td>
                        <td>{{ $hub->hubModel?->title ?? '—' }}</td>
                        <td>{{ $hub->firmwareVersion?->title ?? '—' }}</td>
                        @if ($showWarehouse)
                            <td>
                                @if ($hub->warehouse)
                                    <a data-open-panel="warehouse" href="{{ route('pro.warehouses.show', $hub->warehouse) }}">{{ $hub->warehouse->title }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
