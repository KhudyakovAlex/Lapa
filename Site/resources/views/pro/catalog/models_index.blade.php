@extends('pro.layout')

@section('title', 'Модели устройств — Lapa Pro')

@section('content')
    @php $canUpdate = auth()->user()->hasPermission('catalog', 'update'); @endphp
    <div class="models-layout">
        <div class="models-main">
            <div class="card">
                <div class="models-head">
                    <strong>Модели</strong>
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
                            <th>Название</th>
                            <th>Категория</th>
                            <th>Протокол</th>
                            <th>Описание</th>
                            <th>Предложения</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($models as $model)
                            <tr @if ($selectedModel && $selectedModel->id === $model->id) class="selected" @endif>
                                <td>
                                    @if ($photo = $model->photos->first())
                                        <span class="thumb-wrap">
                                            <img class="model-thumb" src="{{ asset($photo->path) }}" alt="">
                                            <span class="thumb-pop"><img src="{{ asset($photo->path) }}" alt=""></span>
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <a data-open-panel="model" href="{{ route('pro.catalog.models.index', ['category' => $selectedCategory, 'model' => $model->id]) }}">{{ $model->title }}</a>
                                </td>
                                <td>{{ $categories->get($model->category_id)?->title }}</td>
                                <td>
                                    @if ($model->protocol !== 'none')
                                        <span class="badge">{{ $model->protocolLabel() }}</span>
                                    @endif
                                </td>
                                <td>{{ \Illuminate\Support\Str::limit((string) $model->description, 80) }}</td>
                                <td>
                                    @forelse ($model->offers as $offer)
                                        <div>
                                            <a href="{{ $offer->url }}" target="_blank" rel="noopener noreferrer">{{ $offer->label() }}@if ($offer->price !== null) — {{ number_format((float) $offer->price, 2, ',', ' ') }} ₽@endif</a>
                                            @if ($offer->deliveryLabel())
                                                <span class="hint">({{ $offer->deliveryLabel() }})</span>
                                            @endif
                                        </div>
                                    @empty
                                        <span class="hint">—</span>
                                    @endforelse
                                </td>
                                <td class="nowrap">
                                    @if ($canUpdate)
                                        <form class="inline-form" method="post" action="{{ route('pro.catalog.models.move', $model) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="up">
                                            <button class="btn" type="submit" title="Выше" @disabled(! $model->canMoveUp)>↑</button>
                                        </form>
                                        <form class="inline-form" method="post" action="{{ route('pro.catalog.models.move', $model) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="down">
                                            <button class="btn" type="submit" title="Ниже" @disabled(! $model->canMoveDown)>↓</button>
                                        </form>
                                        <a data-open-panel="model" class="btn" href="{{ route('pro.catalog.models.index', ['category' => $selectedCategory, 'model' => $model->id]) }}" title="Изменить">✎</a>
                                        <form class="inline-form" method="post" action="{{ route('pro.catalog.models.destroy', $model) }}"
                                            onsubmit="return confirm('Удалить модель и её предложения?')">
                                            @csrf
                                            @method('delete')
                                            <button class="btn btn-danger" type="submit">×</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="hint">Моделей пока нет.</td></tr>
                        @endforelse
                    </tbody>
                </table>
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
