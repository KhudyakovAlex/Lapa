@extends('pro.layout')

@section('title', 'Вход — Lapa Pro')

@section('content')
    <div class="card" style="max-width: 420px; margin: 48px auto;">
        <h1>Вход в Lapa Pro</h1>
        <form method="post" action="{{ route('pro.login.submit') }}">
            @csrf
            <input id="standalone-login" type="hidden" name="standalone" value="1" disabled>
            @if ($errors->any())
                <div class="errors">{{ $errors->first() }}</div>
            @endif
            <div class="field">
                <label for="login">Логин</label>
                <input id="login" name="login" type="text" value="{{ old('login') }}" autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Пароль</label>
                <input id="password" name="password" type="password" autocomplete="current-password">
            </div>
            <button class="btn btn-primary" type="submit">Войти</button>
        </form>
    </div>
@endsection
