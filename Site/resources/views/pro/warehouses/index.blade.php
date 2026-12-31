@extends('pro.layout')
@section('title', 'Склады — Lapa Pro')
@section('content')
    <div class="models-head">
        <strong>Склады</strong>
        @if (auth()->user()->hasPermission('warehouses', 'update'))
            <a class="btn btn-primary" data-open-panel="warehouse" href="{{ route('pro.warehouses.create') }}">+ склад</a>
        @endif
    </div>
    @if ($warehouses->isEmpty())
        <p class="hint">Складов пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="number">№</th>
                <th scope="col" data-sort="text">Название</th>
                <th scope="col" data-sort="text">Адрес</th>
            </tr></thead>
            <tbody>
                @foreach ($warehouses as $warehouse)
                    <tr>
                        <td class="object-number" data-pin-type="warehouse">{{ $warehouse->id }}</td>
                        <td>
                            <div class="warehouse-title">
                                @include('pro.warehouses._pin')
                                <a data-open-panel="warehouse" href="{{ route('pro.warehouses.show', $warehouse) }}">{{ $warehouse->title }}</a>
                            </div>
                        </td>
                        <td>{{ $warehouse->address }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
