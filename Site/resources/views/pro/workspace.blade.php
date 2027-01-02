@php
    $actor = auth()->user();
    $sections = \App\Services\ProNavigation::forUser($actor);
    $inventory = $sections['inventory'] ?? [];
    $instances = isset($inventory['instances']);
    $tracking = isset($inventory['marketplaces']) && $actor->hasPermission('catalog', 'read');
    $groupTitles = ['catalog' => 'Каталог', 'inventory' => 'Учёт', 'directories' => 'Справочники', 'access' => 'Доступ'];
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
        <a class="client-link mobile-link" href="{{ route('pro.app') }}" target="_self">Для телефона</a>
        @include('pro._client-maintenance')
        <a class="client-link" href="{{ url('/') }}" target="_self">На сайт</a>
        <form method="post" action="{{ route('pro.logout') }}">
            @csrf
            <button type="submit" class="service-action" title="Выйти" aria-label="Выйти"><i data-lucide="log-out"></i></button>
        </form>
    </header>
    <nav aria-label="Панели">
        @foreach ($sections as $group => $items)
            @isset($groupTitles[$group])
                <details data-nav-group="{{ $group }}">
                    <summary>{{ $groupTitles[$group] }}</summary>
            @endisset
            @foreach ($items as $key => $item)
                <a data-key="{{ $key }}" href="{{ $item['url'] }}"><i data-lucide="{{ $item['icon'] }}"></i>{{ $item['title'] }}</a>
            @endforeach
            @isset($groupTitles[$group])
                </details>
            @endisset
        @endforeach
        <details data-nav-group="layouts">
            <summary>Раскладки</summary>
            @foreach ([
                'catalog' => [isset($sections['catalog']), 'columns-3', 'Каталог'],
                'inventory' => [array_diff_key($inventory, ['marketplaces' => true]), 'package', 'Учёт устройств'],
                'access' => [isset($sections['access']), 'panels-top-left', 'Права доступа'],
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
