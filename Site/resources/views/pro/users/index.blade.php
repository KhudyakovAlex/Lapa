@extends('pro.layout')

@section('title', 'Пользователи — Lapa Pro')

@section('content')
    <h1>Пользователи</h1>
    @if (auth()->user()->hasPermission('users', 'update'))
        <p><a data-open-panel="user" class="btn btn-primary" href="{{ route('pro.users.create') }}">Добавить</a></p>
    @endif
    <table>
        <thead>
            <tr><th data-sort="text">Логин</th><th data-sort="text">Роли</th><th data-sort="text">Статус</th><th></th></tr>
        </thead>
        @foreach ($users as $user)
            <tr>
                <td>{{ $user->login }}</td>
                <td>{{ $user->roles->pluck('title')->join(', ') ?: '—' }}</td>
                <td>{{ ['active' => 'Активен', 'invited' => 'Приглашён', 'blocked' => 'Заблокирован', 'disabled' => 'Отключён'][$user->status] ?? $user->status }}</td>
                <td>
                    @if (auth()->user()->hasPermission('users', 'update'))
                        <a class="btn service-action" data-open-panel="user" href="{{ route('pro.users.edit', $user) }}"
                            title="Редактировать" aria-label="Редактировать пользователя {{ $user->login }}"><i data-lucide="pencil"></i></a>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endsection
