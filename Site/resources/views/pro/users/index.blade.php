@extends('pro.layout')

@section('title', 'Пользователи — Lapa Pro')

@section('content')
    <h1>Пользователи</h1>
    @if (auth()->user()->hasPermission('users', 'update'))
        <p><a data-open-panel="user" class="btn btn-primary" href="{{ route('pro.users.create') }}">Добавить</a></p>
    @endif
    <table>
        <tr><th>Логин</th><th>Роли</th><th>Статус</th><th></th></tr>
        @foreach ($users as $user)
            <tr>
                <td>{{ $user->login }}</td>
                <td>{{ $user->roles->pluck('title')->join(', ') ?: '—' }}</td>
                <td>{{ ['active' => 'Активен', 'invited' => 'Приглашён', 'blocked' => 'Заблокирован', 'disabled' => 'Отключён'][$user->status] ?? $user->status }}</td>
                <td>
                    @if (auth()->user()->hasPermission('users', 'update'))
                        <a data-open-panel="user" href="{{ route('pro.users.edit', $user) }}">Редактировать</a>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endsection
