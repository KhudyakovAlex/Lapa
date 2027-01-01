@extends('pro.layout')

@section('title', 'Модели — Lapa Pro')

@section('content')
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
                @if ($canUpdate)
                    <template data-model-actions>
                        <form class="inline-form model-move" method="post">
                            @csrf
                            <button class="btn service-action" name="direction" value="up" type="submit" title="Выше" aria-label="Переместить модель выше"><i data-lucide="arrow-up"></i></button>
                            <button class="btn service-action" name="direction" value="down" type="submit" title="Ниже" aria-label="Переместить модель ниже"><i data-lucide="arrow-down"></i></button>
                        </form>
                        <a data-open-panel="model" class="btn service-action" title="Изменить"><i data-lucide="pencil"></i></a>
                        <form class="inline-form" method="post" onsubmit="return confirm('Удалить модель и её предложения?')">
                            @csrf
                            @method('delete')
                            <button class="btn service-action btn-danger" type="submit" title="Удалить модель"><i data-lucide="x"></i></button>
                        </form>
                    </template>
                @endif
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
                        {!! $tableRows !!}
                    </tbody>
                </table>
                <p class="hint" data-segment-empty hidden>В этой категории нет моделей с выбранными параметрами.</p>
            </div>

            @if ($selectedModel)
                @include('pro.catalog._model_card')
            @endif
            {{-- Содержимое template не активирует формы и не загружает фотографии. --}}
            @if (! $errors->any() && ! session()->hasOldInput())
                @foreach ($models->take(8)->reject(fn ($item) => $item->id === $selectedModel?->id) as $preview)
                    @if ($loop->first)
                        <template data-category-options>
                            @include('pro.catalog._category_options', ['currentCategory' => null])
                        </template>
                    @endif
                    <template data-card="{{ $preview->id }}">
                        @include('pro.catalog._model_card', ['selectedModel' => $preview, 'previewCard' => true])
                    </template>
                @endforeach
            @endif
        </div>
    </div>
@endsection
