@extends('pro.layout')
@section('title', 'Сотрудники — Lapa Pro')
@section('content')
    <div class="models-head">
        <strong>Сотрудники</strong>
        @if (auth()->user()->hasPermission('employees', 'update'))
            <a class="btn btn-primary" data-open-panel="employee" href="{{ route('pro.employees.create') }}">+ сотрудник</a>
        @endif
    </div>
    @if ($employees->isEmpty())
        <p class="hint">Сотрудников пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="number">№</th>
                <th scope="col" data-sort="text">ФИО</th>
                <th scope="col" data-sort="text">Тип</th>
                <th scope="col" data-sort="text">Аккаунт Lapa Pro</th>
                <th scope="col" data-sort="text">Адрес местонахождения</th>
            </tr></thead>
            <tbody>
                @foreach ($employees as $employee)
                    <tr>
                        <td class="object-number" data-pin-type="{{ $employee->type }}">{{ $employee->id }}</td>
                        <td>
                            <div class="warehouse-title">
                                @include('pro.employees._pin')
                                <a data-open-panel="employee" href="{{ route('pro.employees.show', $employee) }}">{{ $employee->title }}</a>
                            </div>
                        </td>
                        <td>{{ \App\Models\Employee::TYPES[$employee->type] }}</td>
                        <td>{{ $employee->user->login }} @if ($employee->user->status !== 'active')<span class="hint">· вход закрыт</span>@endif</td>
                        <td>{{ $employee->address }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
