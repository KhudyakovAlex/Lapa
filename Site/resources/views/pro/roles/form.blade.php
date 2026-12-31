@extends('pro.layout')

@section('title', ($role->exists ? 'Роль' : 'Новая роль').' — Lapa Pro')

@section('content')
    <h1>{{ $role->exists ? 'Роль «'.$role->title.'»' : 'Новая роль' }}</h1>
    @php $canUpdate = auth()->user()->hasPermission('roles', 'update'); @endphp
    <div class="card">
        <fieldset>
        <form method="post" action="{{ $role->exists ? route('pro.roles.update', $role) : route('pro.roles.store') }}">
            @csrf
            @if ($role->exists)
                @method('put')
            @endif
            @if ($errors->any())
                <div class="errors">{{ $errors->first() }}</div>
            @endif

            <div class="field">
                <label for="role-title">Название</label>
                <input id="role-title" name="title" type="text" value="{{ old('title', $role->title) }}"
                    @disabled(! $canUpdate || $role->is_system)>
            </div>

            @if ($role->is_system)
                <p class="hint">Системная роль: название и права не редактируются, доступ у пользователя admin — полный.</p>
            @elseif ($resourceTypes->isNotEmpty() || $panels->isNotEmpty())
                @include('pro.roles._permissions')
            @endif

            @unless ($role->is_system || ! $canUpdate)
                <button class="btn btn-primary" type="submit">Сохранить</button>
            @endunless
            <a class="btn" href="{{ route('pro.roles.index') }}">Назад</a>
        </form>

        </fieldset>
        @if ($canUpdate && $role->exists && ! $role->is_system)
            <form method="post" action="{{ route('pro.roles.destroy', $role) }}" style="margin-top: 16px;" onsubmit="return confirm('Удалить роль?')">
                @csrf
                @method('delete')
                <button class="btn service-action btn-danger" type="submit" title="Удалить роль" aria-label="Удалить роль"><i data-lucide="trash-2"></i></button>
            </form>
        @endif
    </div>
@endsection
