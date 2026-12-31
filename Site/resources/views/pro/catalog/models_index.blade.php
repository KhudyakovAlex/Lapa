@extends('pro.layout')

@section('title', 'Модели — Lapa Pro')

@section('content')
    @php $canUpdate = auth()->user()->hasPermission('catalog', 'update'); @endphp
    @php $shopLogos = []; @endphp
    @php $canViewInstances = auth()->user()->hasPanel('instances') && auth()->user()->hasPermission('instances', 'read'); @endphp
    <div class="models-layout">
        <div class="models-main">
            <div class="card">
                <div class="models-head">
                    <strong>Модели</strong>
                    <select data-archive-filter aria-label="Фильтр по архиву">
                        <option value="">Все модели</option>
                        <option value="active">Активные</option>
                        <option value="archived">В архиве</option>
                    </select>
                    <select data-segment-filter aria-label="Фильтр по сегменту">
                        <option value="">Все сегменты</option>
                        @foreach (\App\Models\DeviceModel::SEGMENTS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($canUpdate)
                        <a data-open-panel="model" class="btn btn-primary" href="{{ route('pro.catalog.models.create', ['category_id' => $selectedCategory]) }}">+ модель</a>
                    @endif
                </div>
                <div class="category-path" aria-label="Путь к категории">
                    <a href="{{ route('pro.catalog.models.index') }}" @if (! $categoryPath) aria-current="location" @endif>Все модели</a>
                    @foreach ($categoryPath as $category)
                        <span aria-hidden="true">/</span>
                        @if ($loop->last)
                            <span aria-current="location">{{ $category->title }}</span>
                        @else
                            <a href="{{ route('pro.catalog.models.index', ['category' => $category->id]) }}">{{ $category->title }}</a>
                        @endif
                    @endforeach
                </div>
                <table class="models-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th data-sort="text">Название</th>
                            <th class="protocol-cell" data-sort="text">Протокол</th>
                            <th data-sort="number">Сегмент</th>
                            <th class="offer-stat" data-sort="number">Предложений</th>
                            <th class="offer-stat" data-sort="number">Мин. цена</th>
                            <th class="offer-stat" data-sort="number">Мин. срок</th>
                            <th class="offer-stat" data-sort="number">Макс. рейтинг</th>
                            <th class="offer-stat" data-sort="number" title="Сумма по предложениям с известным числом отзывов">Всего отзывов</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($models as $model)
                            <tr data-segment="{{ $model->segment }}" data-archive="{{ $model->archived_at ? 'archived' : 'active' }}" @if ($selectedModel && $selectedModel->id === $model->id) class="selected" @endif>
                                <td>
                                    @if ($photo = $model->photos->first())
                                        @php $photoUrl = asset($photo->path); @endphp
                                        <span class="thumb-wrap">
                                            <img class="model-thumb" src="{{ $photoUrl }}" alt="" loading="lazy" decoding="async">
                                            <span class="thumb-pop"><img src="{{ $photoUrl }}" alt="" loading="lazy" decoding="async"></span>
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <a data-open-panel="model" href="{{ route('pro.catalog.models.index', ['category' => $selectedCategory, 'model' => $model->id]) }}">{{ $model->title }}</a>
                                    @if ($model->archived_at)
                                        <span class="archive-label">В архиве</span>
                                    @endif
                                    @isset($model->available_count)
                                        <div class="hint" data-part-counts>
                                            <a data-open-panel="instances" href="{{ route('pro.instances.index', ['model' => $model->id]) }}">Свободно {{ $model->available_count }} · В хабах {{ $model->installed_count }} · Ожидается {{ $model->expected_count }}</a>
                                        </div>
                                    @endisset
                                </td>
                                <td class="protocol-cell" data-value="{{ $model->protocol === 'none' ? '' : $model->protocolLabel() }}">
                                    @if ($model->protocol !== 'none' && ($logo = $model->protocolEntry?->logo))
                                        <img class="catalog-logo" src="{{ asset('logos/'.$logo) }}"
                                            alt="{{ $model->protocolLabel() }}" title="{{ $model->protocolLabel() }}">
                                    @elseif ($model->protocol !== 'none')
                                        {{ $model->protocolLabel() }}
                                    @endif
                                </td>
                                <td data-value="{{ array_search($model->segment, array_keys($model::SEGMENTS), true) }}">
                                    <span class="badge segment-{{ $model->segment }}">{{ $model::SEGMENTS[$model->segment] }}</span>
                                </td>
                                @php
                                    $minPrice = $model->offers->min('price');
                                    $minDays = $model->offers->min('delivery_from');
                                    $rating = $model->offers->max('rating');
                                    $reviews = $model->offers->pluck('reviews_count')->filter(fn ($count) => $count !== null);
                                    $reviewCount = $reviews->isEmpty() ? null : $reviews->sum();
                                    $offersByShop = $model->offers->groupBy(fn ($offer) => $offer->marketplace())->forget('');
                                @endphp
                                <td class="offer-stat" data-value="{{ $model->offers->count() }}">
                                    @foreach ($offersByShop as $shop => $offers)
                                        @php $offer = $offers->whereNotNull('price')->sortBy('price', SORT_NUMERIC)->first() ?? $offers->first(); @endphp
                                        <a href="{{ $offer->url }}" target="_blank" rel="noopener noreferrer">
                                            {!! $shopLogos[$shop] ??= view('pro.catalog._shop_logo', compact('shop'))->render() !!}
                                        </a>
                                    @endforeach
                                    <span class="offer-count">{{ $model->offers->count() }}</span>
                                </td>
                                <td class="offer-stat" data-value="{{ $minPrice }}">{{ $minPrice === null ? '—' : number_format((float) $minPrice, 2, ',', ' ').' ₽' }}</td>
                                <td class="offer-stat" data-value="{{ $minDays }}">{{ $minDays === null ? '—' : $minDays.' дн.' }}</td>
                                <td class="offer-stat" data-value="{{ $rating }}">{{ \App\Models\DeviceOffer::ratingLabel($rating) }}</td>
                                <td class="offer-stat" data-value="{{ $reviewCount }}" title="Известно для {{ $reviews->count() }} из {{ $model->offers->count() }} предложений">{{ $reviewCount === null ? '—' : number_format($reviewCount, 0, ',', ' ') }}</td>
                                <td class="nowrap">
                                    @if ($canUpdate)
                                        <form class="inline-form model-move" method="post" action="{{ route('pro.catalog.models.move', $model) }}">
                                            @csrf
                                            <button class="btn service-action" name="direction" value="up" type="submit" title="Выше" aria-label="Переместить модель выше" @disabled(! $model->canMoveUp)><i data-lucide="arrow-up"></i></button>
                                            <button class="btn service-action" name="direction" value="down" type="submit" title="Ниже" aria-label="Переместить модель ниже" @disabled(! $model->canMoveDown)><i data-lucide="arrow-down"></i></button>
                                        </form>
                                        <a data-open-panel="model" class="btn service-action" href="{{ route('pro.catalog.models.index', ['category' => $selectedCategory, 'model' => $model->id]) }}"
                                            title="Изменить" aria-label="Изменить модель «{{ $model->title }}»"><i data-lucide="pencil"></i></a>
                                        <form class="inline-form" method="post" action="{{ route('pro.catalog.models.destroy', $model) }}"
                                            onsubmit="return confirm('Удалить модель и её предложения?')">
                                            @csrf
                                            @method('delete')
                                            <button class="btn service-action btn-danger" type="submit" title="Удалить модель" aria-label="Удалить модель «{{ $model->title }}»"><i data-lucide="x"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="hint">Моделей пока нет.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <p class="hint" data-segment-empty hidden>В этой категории нет моделей с выбранными параметрами.</p>
            </div>

            @if ($selectedModel)
                @include('pro.catalog._model_card')
            @endif
            {{-- Содержимое template не активирует формы и не загружает фотографии. --}}
            @if (! $errors->any() && ! session()->hasOldInput())
                @foreach ($models->take(8) as $preview)
                    @continue($preview->id === $selectedModel?->id)
                    <template data-card="{{ $preview->id }}">
                        @include('pro.catalog._model_card', ['selectedModel' => $preview])
                    </template>
                @endforeach
            @endif
        </div>
    </div>
@endsection
