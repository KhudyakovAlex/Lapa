<header class="bar">
    <button type="button" class="back" aria-label="Назад" hidden><i data-lucide="arrow-left"></i></button>
    <strong id="screen-title">Lapa Pro</strong>
    @include('pro._client-maintenance')
    <button type="button" class="reload" aria-label="Обновить"><i data-lucide="refresh-cw"></i></button>
    <a href="#profile" class="profile" data-user="{{ $actor->id }}" aria-label="Профиль {{ $actor->login }}">{{ mb_strtoupper(mb_substr($actor->login, 0, 1)) }}</a>
</header>
<nav class="tabs" aria-label="Разделы">
    @php
        $titles = ['catalog' => 'Каталог', 'inventory' => 'Учёт', 'directories' => 'Справочники', 'access' => 'Доступ'];
        $icons = ['catalog' => 'folder-tree', 'inventory' => 'package', 'directories' => 'list', 'access' => 'shield-check'];
    @endphp
    @foreach ($sections as $group => $items)
        @if ($group === 'main')
            @foreach ($items as $item)
                <a class="tab" data-group="main" href="#{{ parse_url($item['url'], PHP_URL_PATH) }}">
                    <i data-lucide="{{ $item['icon'] }}"></i>{{ $item['title'] }}
                </a>
            @endforeach
        @else
            <button type="button" class="tab" data-group="{{ $group }}" popovertarget="panels-{{ $group }}">
                <i data-lucide="{{ $icons[$group] }}"></i>{{ $titles[$group] }}
            </button>
            <div class="panel-menu" id="panels-{{ $group }}" popover aria-label="{{ $titles[$group] }}">
                <strong>{{ $titles[$group] }}</strong>
                @foreach ($items as $key => $item)
                    <a href="#{{ parse_url($item['url'], PHP_URL_PATH) }}{{ $key === 'marketplaces' ? '?accounts=1' : '' }}">
                        <i data-lucide="{{ $item['icon'] }}"></i>{{ $item['title'] }}
                    </a>
                    @if ($key === 'instances')
                        <a href="#scan"><i data-lucide="scan-line"></i>Сканер</a>
                    @elseif ($key === 'marketplaces' && $purchases)
                        <a href="#/pro/marketplaces"><i data-lucide="shopping-bag"></i>Закупки</a>
                    @endif
                @endforeach
            </div>
        @endif
    @endforeach
</nav>
<div id="feedback" role="status" hidden></div>
@if (isset($sections['main']['map']))
    <template id="pick-location">
        <dialog class="pick-location">
            <button type="button" class="btn">← Назад</button>
            <span>Выберите точку</span>
            @include('pro._map')
        </dialog>
    </template>
@endif
<template id="profile">
    <div class="person"><span class="profile">{{ mb_strtoupper(mb_substr($actor->login, 0, 1)) }}</span>
        <strong>{{ $actor->login }}</strong>
        <form method="post" action="{{ route('pro.logout') }}">@csrf<button class="btn">Выйти</button></form>
    </div>
</template>
@if ($stock)
    <template id="scan">
        <div class="scanner">
            <div class="finder"><i data-lucide="qr-code"></i><video data-viewfinder muted playsinline hidden aria-label="Считывание QR"></video></div>
            <p role="status" aria-live="polite">Считайте QR с этикетки LAPA, чтобы открыть карточку экземпляра.</p>
            <div class="scan-actions">
                <button class="btn btn-primary" type="button" data-camera>Камера</button>
                <button class="btn" type="button" data-photo>Фото QR</button>
                <input type="file" accept="image/*" data-qr-photo hidden>
            </div>
            <form id="lookup">
                <label for="number">Или введите номер вручную</label>
                <div class="scan-actions">
                    <input id="number" type="text" inputmode="numeric" autocomplete="off" placeholder="00000001" required>
                    <button class="btn">Открыть</button>
                </div>
            </form>
        </div>
    </template>
@endif
