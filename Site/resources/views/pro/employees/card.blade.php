@extends('pro.layout')
@section('title', ($employee->title ?? 'Новый сотрудник').' — Lapa Pro')
@section('content')
    <h1 class="warehouse-title">
        @include('pro.employees._pin')
        {{ $employee->title ?? 'Новый сотрудник' }}
    </h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    @if ($canEdit && auth()->user()->hasPanel('users') && auth()->user()->hasPermission('users', 'update'))
        <a data-open-panel="user" href="{{ route('pro.users.create') }}">+ Создать аккаунт Lapa Pro</a>
    @endif
    @if ($accounts->isEmpty())
        <p class="hint">Нет свободных аккаунтов. Сначала создайте пользователя Lapa Pro.</p>
    @else
        <form method="post" data-employee-form="{{ $employee->id }}" action="{{ $employee->exists ? route('pro.employees.update', $employee) : route('pro.employees.store') }}">
            @csrf
            @if ($employee->exists) @method('put') @endif
            <fieldset @disabled(! $canEdit)>
                <label class="field">ФИО
                    <input type="text" name="title" maxlength="255" required value="{{ old('title', $employee->title) }}">
                </label>
                <label class="field">Тип сотрудника
                    <select name="type" required>
                        <option value="">Выберите тип</option>
                        @foreach (\App\Models\Employee::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(old('type', $employee->type) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">Аккаунт Lapa Pro
                    <select name="user_id" required>
                        <option value="">Выберите аккаунт</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected(old('user_id', $employee->user_id) == $account->id)>{{ $account->login }}{{ $account->status === 'active' ? '' : ' · вход закрыт' }}</option>
                        @endforeach
                    </select>
                </label>
                <x-map-location kind="employee" label="Адрес местонахождения" placement-label="Указать место сотрудника на карте" :record="$employee" :can-edit="$canEdit" />
                @if ($canEdit)
                    <button class="btn btn-primary">{{ $employee->exists ? 'Сохранить' : 'Добавить сотрудника' }}</button>
                @endif
            </fieldset>
        </form>
    @endif
@endsection
