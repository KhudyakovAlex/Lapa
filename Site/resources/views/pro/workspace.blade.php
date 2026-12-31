@php
    $actor = auth()->user();
    $instances = $actor->hasPanel('instances') && $actor->hasPermission('instances', 'read');
    $canSeeWarehouses = \App\Models\Warehouse::visibleTo($actor);
    $canSeeEmployees = \App\Models\Employee::visibleTo($actor);
    $canSeeOrders = \App\Models\Order::visibleTo($actor);
    $hubs = $actor->hasPanel('hubs') && $actor->hasPermission('hubs', 'read');
    $kits = $actor->hasPanel('kits') && $actor->hasPermission('kits', 'read');
    $marketplaces = Route::has('pro.marketplaces.index') && $actor->hasPanel('marketplaces') && $actor->hasPermission('marketplaces', 'read');
    $tracking = $marketplaces && $actor->hasPermission('catalog', 'read');
    $catalog = $actor->hasPanel('catalog') && $actor->hasPermission('catalog', 'read');
    $directories = $actor->hasPermission('directories', 'read');
    $protocols = $directories && $actor->hasPanel('protocols');
    $marketplaceDirectory = $directories && $actor->hasPanel('marketplace-directory');
    $hubModels = $actor->hasPanel('hub-models') && $actor->hasPermission('hub-models', 'read');
    $firmwareVersions = $directories && $actor->hasPanel('firmware-versions');
    $users = $actor->hasPanel('users') && $actor->hasPermission('users', 'read');
    $roles = $actor->hasPanel('roles') && $actor->hasPermission('roles', 'read');
@endphp
<div id="workspace" data-user="{{ $actor->id }}" data-layouts-url="{{ route('pro.layouts.index') }}">
    <header>
        <a class="brand" href="{{ route('pro.dashboard') }}"><i data-lucide="paw-print"></i>Lapa <b>PRO</b></a>
        <button type="button" class="service-action" id="toggle" title="Боковое меню" aria-label="Боковое меню"><i data-lucide="panel-left"></i></button>
        <span id="notice" role="status"></span>
        @if ($tracking)
            <button type="button" class="btn" id="market-alert-count" popovertarget="market-alerts" hidden></button>
            <div id="market-alerts" popover data-url="{{ route('pro.marketplaces.alerts') }}" data-stock="{{ (int) $instances }}"></div>
        @endif
        <span class="account"><i data-lucide="circle-user"></i>{{ $actor->login }}</span>
        <select id="pro-scale" aria-label="Масштаб Lapa Pro" title="Масштаб Lapa Pro">
            @for ($scale = 70; $scale <= 150; $scale += 10)
                <option value="{{ $scale }}" @selected($scale === 100)>{{ $scale }}%</option>
            @endfor
        </select>
        <a class="client-link" href="{{ url('/') }}" target="_self">На сайт</a>
        <form method="post" action="{{ route('pro.logout') }}">
            @csrf
            <button type="submit" class="service-action" title="Выйти" aria-label="Выйти"><i data-lucide="log-out"></i></button>
        </form>
    </header>
    <nav aria-label="Панели">
        @if (Route::has('pro.map'))
            <a data-key="map" href="{{ route('pro.map') }}"><i data-lucide="map"></i>Карта</a>
        @endif
        @if ($catalog)
            <details data-nav-group="catalog">
                <summary>Каталог</summary>
                <a data-key="tree" href="{{ route('pro.catalog.index') }}"><i data-lucide="folder-tree"></i>Категории</a>
                <a data-key="models" href="{{ route('pro.catalog.models.index') }}"><i data-lucide="boxes"></i>Модели</a>
            </details>
        @endif
        @if ($canSeeOrders || $canSeeEmployees || $canSeeWarehouses || $instances || $hubModels || $hubs || $kits || $marketplaces)
            <details data-nav-group="inventory">
                <summary>Учёт</summary>
                @if ($canSeeOrders)
                    <a data-key="orders" href="{{ route('pro.orders.index') }}"><i data-lucide="clipboard-list"></i>Заказы</a>
                @endif
                @if ($canSeeEmployees)
                    <a data-key="employees" href="{{ route('pro.employees.index') }}"><i data-lucide="contact-round"></i>Сотрудники</a>
                @endif
                @if ($canSeeWarehouses)
                    <a data-key="warehouses" href="{{ route('pro.warehouses.index') }}"><i data-lucide="warehouse"></i>Склады</a>
                @endif
                @if ($instances)
                    <a data-key="instances" href="{{ route('pro.instances.index') }}"><i data-lucide="package"></i>Экземпляры</a>
                @endif
                @if ($hubModels)
                    <a data-key="hub-models" href="{{ route('pro.hub-models.index') }}"><i data-lucide="boxes"></i>Модели хабов</a>
                @endif
                @if ($hubs)
                    <a data-key="hubs" href="{{ route('pro.hubs.index') }}"><i data-lucide="router"></i>Хабы</a>
                @endif
                @if ($kits)
                    <a data-key="kits" href="{{ route('pro.kits.index') }}"><i data-lucide="package-open"></i>Комплекты</a>
                @endif
                @if ($marketplaces)
                    <a data-key="marketplaces" href="{{ route('pro.marketplaces.index') }}"><i data-lucide="store"></i>Мои маркетплейсы</a>
                @endif
            </details>
        @endif
        @if ($protocols || $marketplaceDirectory || $firmwareVersions)
            <details data-nav-group="directories">
                <summary>Справочники</summary>
                @if ($protocols)
                    <a data-key="protocols" href="{{ route('pro.protocols.index') }}"><i data-lucide="list"></i>Протоколы</a>
                @endif
                @if ($marketplaceDirectory)
                    <a data-key="marketplace-directory" href="{{ route('pro.marketplace-directory.index') }}"><i data-lucide="store"></i>Маркетплейсы</a>
                @endif
                @if ($firmwareVersions)
                    <a data-key="firmware-versions" href="{{ route('pro.firmware-versions.index') }}"><i data-lucide="list"></i>Версии прошивки</a>
                @endif
            </details>
        @endif
        @if ($users || $roles)
            <details data-nav-group="access">
                <summary>Доступ</summary>
                @if ($users)
                    <a data-key="users" href="{{ route('pro.users.index') }}"><i data-lucide="users"></i>Пользователи</a>
                @endif
                @if ($roles)
                    <a data-key="roles" href="{{ route('pro.roles.index') }}"><i data-lucide="shield-check"></i>Роли и права</a>
                @endif
            </details>
        @endif
        <details data-nav-group="layouts">
            <summary>Раскладки</summary>
            @foreach ([
                'catalog' => [$catalog, 'columns-3', 'Каталог'],
                'inventory' => [$canSeeOrders || $canSeeEmployees || $canSeeWarehouses || $instances || $hubModels || $hubs || $kits, 'package', 'Учёт устройств'],
                'access' => [$users || $roles, 'panels-top-left', 'Права доступа'],
            ] as $key => [$available, $icon, $title])
                @if ($available)
                    <div class="layout-row">
                        <button type="button" data-layout="{{ $key }}"><i data-lucide="{{ $icon }}"></i>{{ $title }}</button>
                        @if ($actor->isAdmin())
                            <button type="button" class="service-action layout-action" data-overwrite-default="{{ $key }}"
                                title="Перезаписать для всех: {{ $title }}" aria-label="Перезаписать для всех: {{ $title }}"><i data-lucide="save"></i></button>
                        @endif
                    </div>
                @endif
            @endforeach
            <div id="personal-layouts"></div>
            <div id="browser-layouts" hidden></div>
            <button id="save"><i data-lucide="plus"></i>Сохранить как…</button>
        </details>
    </nav>
    <div id="dock"></div>
</div>
