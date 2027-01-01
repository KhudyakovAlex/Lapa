@extends('pro.layout')
@section('title', 'Мои маркетплейсы — Lapa Pro')
@section('content')
    <div class="marketplaces" data-marketplaces="{{ auth()->id() }}">
        <h1>Мои маркетплейсы</h1>
        @if ($overview)
            <div data-summary="{{ route('pro.marketplaces.summary') }}">@include('pro._purchase_summary')</div>
        @endif
        @if ($canUpdate && $canReadCatalog && $accounts->isNotEmpty())
            <p class="hint">Автопроверка запускается сразу после включения, затем каждые 24 часа, пока открыт Pro. После отправки этап меняется на «В пути на склад», если у вас есть права на изменение экземпляров. Приёмка вручную.</p>
            <p class="hint">«Искать новые» и синхронизация сверяют количество и суммы. Автосоздание для повторных заказов включается в карточке конкретной закупки. Остальные позиции требуют выбора.</p>
        @endif
        <p class="hint">Войдите на площадку в этом профиле Chrome и проверьте аккаунт. Расширение сравнит признаки загруженных заказов в браузере.</p>
        @if ($errors->any())
            <p class="errors">{{ $errors->first() }}</p>
        @endif
        @foreach ($shops as $shop => [$title, $url])
            <section data-shop="{{ $shop }}" data-detached="{{ session('detached.'.$shop) }}">
                <div class="market-head">
                    @include('pro.catalog._shop_logo', ['shop' => $shop, 'logoOnly' => true])
                    <h2>{{ $title }}</h2>
                    @if ($shop === 'wb' && $canUpdate && $canReadCatalog)
                        <a href="https://www.wildberries.ru/lk/receipts/get" target="_blank" rel="noreferrer">Открыть чеки WB</a>
                    @endif
                    <a href="{{ $url }}" target="_blank" rel="noreferrer">Открыть заказы</a>
                    <button class="btn" type="button" data-check>Проверить аккаунт</button>
                </div>
                @if ($shop === 'ozon' && $canUpdate && $canReadCatalog && $accounts->has($shop))
                    <p class="hint">Если в заказе не указано количество упаковок, при синхронизации и пробном прогоне Лапа проверит чек Ozon. При необходимости можно выбрать PDF вручную.</p>
                @endif
                @if ($shop === 'wb' && $canUpdate && $canReadCatalog && $accounts->has($shop))
                    <p class="hint">При синхронизации и пробном прогоне Лапа сама ищет чеки WB. Если чек не найден, откройте его в этом окне Chrome и повторите проверку.</p>
                @endif
                @foreach ($accounts->get($shop, []) as $account)
                    <div class="market-row" data-connection="{{ $account->connection_key }}" data-account-id="{{ $account->id }}">
                        <strong>{{ $account->name }}</strong>
                        @if ($canUpdate)
                            @if ($canReadCatalog)
                                <button type="button" class="btn btn-primary" data-sync="{{ route('pro.marketplaces.preview', $account->id) }}">Синхронизировать</button>
                                <button type="button" class="btn" data-dry-run>Пробный прогон</button>
                                <button type="button" class="btn" data-market-settings>Правила и журнал</button>
                                <button type="button" class="btn" data-track>Проверить статусы</button>
                                <label><input type="checkbox" data-automatic> Автопроверка</label>
                                <label><input type="checkbox" data-discover> Искать новые</label>
                                <button type="button" class="btn" data-suggestions hidden>К сверке</button>
                            @endif
                            <form method="post" class="inline-form" action="{{ route('pro.marketplaces.destroy', $account->id) }}">
                                @csrf @method('delete')
                                <button class="btn service-action" title="Отключить" aria-label="Отключить {{ $account->name }}"><i data-lucide="trash-2"></i></button>
                            </form>
                        @endif
                        @if ($canUpdate && $canReadCatalog)
                            <span class="hint" role="status" data-track-result></span>
                        @endif
                    </div>
                    @if ($canUpdate && $canReadCatalog)
                        <div hidden data-preview>
                            <p role="status"></p>
                            <div data-review></div>
                            @if (auth()->user()->hasPermission('catalog', 'update'))
                                <a data-open-panel="model" href="{{ route('pro.catalog.models.create') }}">+ модель</a>
                            @endif
                        </div>
                    @endif
                @endforeach
                <p class="hint" role="status" data-account-status>{{ $accounts->has($shop) ? 'Текущий аккаунт не проверен.' : 'Нет подключённых аккаунтов.' }}</p>
                @if ($canUpdate)
                    <form hidden data-connect method="post" action="{{ route('pro.marketplaces.store') }}">
                        @csrf
                        <input type="hidden" name="shop" value="{{ $shop }}">
                        <input type="hidden" name="connection_key">
                        <label for="market-{{ $shop }}">Название аккаунта {{ $title }}</label>
                        <div class="market-row">
                            <input type="text" name="name" required maxlength="80" id="market-{{ $shop }}" placeholder="Например, Рабочий" autocomplete="off">
                            <button class="btn btn-primary">Подключить</button>
                        </div>
                    </form>
                @endif
            </section>
        @endforeach
        <div data-history>@include('pro._purchases')</div>
        <p class="hint">На WB и AliExpress для повторного распознавания нужен хотя бы один ранее проверенный заказ. После смены аккаунта повторите проверку.</p>
    </div>
@endsection
