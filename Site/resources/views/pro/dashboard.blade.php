@extends('pro.layout')

@section('title', 'Сводка — Lapa Pro')

@section('content')
    @isset($layouts)
        <script type="application/json" id="initial-layouts">{!! \Illuminate\Support\Js::encode($layouts) !!}</script>
    @endisset
    <h1>Сводка</h1>
    <div class="card">
        <p>Служебный раздел Lapa Pro. Вы вошли как <strong>{{ auth()->user()->login }}</strong>.</p>
        @if (auth()->user()->hasPanel('users'))
            <p><a class="btn" href="{{ route('pro.users.index') }}">Пользователи</a></p>
        @endif
        @if (auth()->user()->hasPanel('roles'))
            <p><a class="btn" href="{{ route('pro.roles.index') }}">Роли</a></p>
        @endif
        @if (auth()->user()->hasPanel('catalog'))
            <p><a class="btn" href="{{ route('pro.catalog.index') }}">Каталог устройств</a></p>
        @endif
    </div>
@endsection
