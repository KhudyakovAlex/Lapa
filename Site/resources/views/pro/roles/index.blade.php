@extends('pro.layout')

@section('title', 'Роли — Lapa Pro')

@section('content')
    <h1>Роли</h1>
    @if (auth()->user()->hasPermission('roles', 'update'))
        <p><a data-open-panel="role" class="btn btn-primary" href="{{ route('pro.roles.create') }}">Добавить</a></p>
    @endif
    <table>
        <thead>
            <tr><th data-sort="text">Название</th><th data-sort="number">Пользователей</th><th data-sort="number">Прав</th><th></th></tr>
        </thead>
        @foreach ($roles as $role)
            <tr>
                <td data-value="{{ $role->title }}">{{ $role->title }} @if ($role->is_system)<span class="hint">(системная)</span>@endif</td>
                <td>{{ $role->users_count }}</td>
                <td>{{ $role->permissions_count }}</td>
                <td>
                    <a class="btn service-action" data-open-panel="role" href="{{ route('pro.roles.edit', $role) }}"
                        title="{{ $role->is_system ? 'Просмотр' : 'Редактировать' }}" aria-label="{{ $role->is_system ? 'Просмотр роли' : 'Редактировать роль' }} «{{ $role->title }}»"><i data-lucide="{{ $role->is_system ? 'eye' : 'pencil' }}"></i></a>
                </td>
            </tr>
        @endforeach
    </table>
@endsection
