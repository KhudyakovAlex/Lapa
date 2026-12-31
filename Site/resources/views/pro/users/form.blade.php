@extends('pro.layout')

@section('title', ($user->exists ? 'Пользователь' : 'Новый пользователь').' — Lapa Pro')

@section('content')
    <h1>{{ $user->exists ? 'Пользователь '.$user->login : 'Новый пользователь' }}</h1>
    <div class="card">
        <form method="post" action="{{ $user->exists ? route('pro.users.update', $user) : route('pro.users.store') }}">
            @csrf
            @if ($user->exists)
                @method('put')
            @endif
            @if ($errors->any())
                <div class="errors">{{ $errors->first() }}</div>
            @endif

            @unless ($user->isAdmin())
                <div class="field">
                    <label for="login">Логин</label>
                    <input id="login" name="login" type="text" value="{{ old('login', $user->login) }}">
                    <div class="hint">a-z, 0-9, точка, подчёркивание; 3–32 символа</div>
                </div>
            @endunless

            <div class="field">
                <label for="password">{{ $user->exists ? 'Новый пароль (пусто — не менять)' : 'Пароль' }}</label>
                <input id="password" name="password" type="password" autocomplete="new-password">
            </div>

            @unless ($user->isAdmin())
                @if ($user->exists)
                    <div class="field">
                        <label for="status">Статус</label>
                        <select id="status" name="status">
                            @foreach (['active' => 'Активен', 'invited' => 'Приглашён', 'blocked' => 'Заблокирован'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $user->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="field">
                    <label>Роли</label>
                    @foreach ($roles as $role)
                        <label style="font-weight: 400; display: inline-flex; gap: 6px; margin-right: 12px;">
                            <input type="checkbox" name="roles[]" value="{{ $role->id }}"
                                @checked(in_array($role->id, old('roles', $user->exists ? $user->roles->pluck('id')->all() : [])))>
                            {{ $role->title }}
                        </label>
                    @endforeach
                </div>
            @endunless

            <button class="btn btn-primary" type="submit">Сохранить</button>
            <a class="btn" href="{{ route('pro.users.index') }}">Назад</a>
        </form>

        @if ($user->exists && ! $user->isAdmin() && auth()->user()->id !== $user->id)
            <form method="post" action="{{ route('pro.users.destroy', $user) }}" style="margin-top: 16px;">
                @csrf
                @method('delete')
                <button class="btn service-action btn-danger" type="submit" title="Отключить пользователя" aria-label="Отключить пользователя"><i data-lucide="user-x"></i></button>
            </form>
        @endif
    </div>
@endsection
