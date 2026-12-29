@php
    $actor = auth()->user();
    $catalog = $actor->hasPanel('catalog') && $actor->hasPermission('catalog', 'read');
    $users = $actor->hasPanel('users') && $actor->hasPermission('users', 'read');
    $roles = $actor->hasPanel('roles') && $actor->hasPermission('roles', 'read');
@endphp
<div id="workspace" data-user="{{ $actor->id }}">
    <header>
        <a class="brand" href="{{ route('pro.dashboard') }}"><i data-lucide="paw-print"></i>Lapa <b>PRO</b></a>
        <button id="toggle" title="Боковое меню"><i data-lucide="panel-left"></i></button>
        <span id="notice" role="status"></span>
        <span class="account"><i data-lucide="circle-user"></i>{{ $actor->login }}</span>
        <a class="client-link" href="{{ url('/') }}" target="_self">На сайт</a>
        <form method="post" action="{{ route('pro.logout') }}">
            @csrf
            <button type="submit" title="Выйти"><i data-lucide="log-out"></i>Выйти</button>
        </form>
    </header>
    <nav aria-label="Панели">
        @if ($catalog)
            <h2>Каталог</h2>
            <a data-key="tree" href="{{ route('pro.catalog.index') }}"><i data-lucide="folder-tree"></i>Категории</a>
            <a data-key="models" href="{{ route('pro.catalog.models.index') }}"><i data-lucide="boxes"></i>Модели устройств</a>
        @endif
        @if ($users || $roles)
            <h2>Доступ</h2>
            @if ($users)
                <a data-key="users" href="{{ route('pro.users.index') }}"><i data-lucide="users"></i>Пользователи</a>
            @endif
            @if ($roles)
                <a data-key="roles" href="{{ route('pro.roles.index') }}"><i data-lucide="shield-check"></i>Роли и права</a>
            @endif
        @endif
        <h2>Раскладки</h2>
        @if ($catalog)
            <button data-layout="catalog"><i data-lucide="columns-3"></i>Каталог</button>
        @endif
        @if ($users || $roles)
            <button data-layout="access"><i data-lucide="panels-top-left"></i>Права доступа</button>
        @endif
        <div id="presets"></div>
        <button id="save"><i data-lucide="plus"></i>Сохранить как…</button>
    </nav>
    <div id="dock"></div>
</div>
