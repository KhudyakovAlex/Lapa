@extends('pro.layout')

@section('title', 'Роли — Lapa Pro')

@section('content')
    <h1>Роли</h1>
    @if (auth()->user()->hasPermission('roles', 'update'))
        <p><a data-open-panel="role" class="btn btn-primary" href="{{ route('pro.roles.create') }}">Добавить</a></p>
    @endif
    <table>
        <tr><th>Название</th><th>Пользователей</th><th>Прав</th><th></th></tr>
        @foreach ($roles as $role)
            <tr>
                <td>{{ $role->title }} @if ($role->is_system)<span class="hint">(системная)</span>@endif</td>
                <td>{{ $role->users_count }}</td>
                <td>{{ $role->permissions_count }}</td>
                <td>
                    <a data-open-panel="role" href="{{ route('pro.roles.edit', $role) }}">{{ $role->is_system ? 'Просмотр' : 'Редактировать' }}</a>
                </td>
            </tr>
        @endforeach
    </table>
@endsection
