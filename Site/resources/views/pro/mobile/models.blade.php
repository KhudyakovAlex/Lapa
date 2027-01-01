@extends('pro.layout')
@section('content')
    @if ($selectedModel)
        @php $model = $selectedModel; @endphp
        @if ($photo = $model->photos->first())
            <a target="_blank" rel="noopener" href="{{ asset($photo->path) }}"><img class="product" src="{{ asset($photo->path) }}" alt=""></a>
        @endif
        <h1>{{ $model->displayTitle() }}</h1>
        <p class="hint">{{ $categories->get($model->category_id)?->title }} · №{{ $model->id }} · {{ $model->protocolLabel() }}</p>
        @if ($model->description)<p>{{ $model->description }}</p>@endif
        @if ($canViewInstances)
            <a class="row" href="#/pro/instances?model={{ $model->id }}"><i data-lucide="package"></i>Экземпляры модели<i data-lucide="chevron-right"></i></a>
        @endif
        <h2>Предложения</h2>
        <div class="list">
            @forelse ($model->offers->sortBy(fn ($offer) => $offer->price ?? INF) as $offer)
                <a class="row" href="{{ $offer->url }}" target="_blank" rel="noopener noreferrer">
                    <span class="info"><strong>{{ $offer->label() }} · {{ $offer->price === null ? 'Цена не указана' : number_format((float) $offer->price, 2, ',', ' ').' ₽' }}</strong>
                    <small>{{ $offer->deliveryLabel() ?? 'Срок не указан' }} @if($offer->rating) · ★ {{ $offer->rating }} @endif</small>
                    @if ($offer->seller)<small>{{ $offer->seller }}</small>@endif</span>
                    <i data-lucide="arrow-up-right"></i>
                </a>
            @empty
                <p class="empty">Активных предложений нет.</p>
            @endforelse
        </div>
    @else
        <h1>Модели <small data-count>{{ $models->count() }}</small></h1>
        <div class="filters">
            <label class="search"><i data-lucide="search"></i><input type="search" aria-label="Поиск модели" placeholder="Название, категория или номер"></label>
            <div class="filter-row">
                <select name="category" aria-label="Категория"><option value="">Все категории</option>
                    @foreach ($categories->only($models->pluck('category_id')->all())->sortBy('title') as $category)
                        <option value="{{ $category->id }}">{{ $category->title }}</option>
                    @endforeach
                </select>
                <select name="archive" aria-label="Наличие"><option value="">Все модели</option><option value="active">В продаже</option><option value="archived">В архиве</option></select>
            </div>
            <button class="clear" type="button" hidden>Сбросить фильтры</button>
        </div>
        <div class="list">
            @foreach ($models as $model)
                <a class="row" href="#/pro/catalog/models?model={{ $model->id }}" data-entry="{{ $model->id }}" data-category="{{ $model->category_id }}" data-archive="{{ $model->archived_at ? 'archived' : 'active' }}">
                    <span class="thumb">
                        @if ($photo = $model->photos->first())
                            @php $thumb = 'build/catalog/'.basename($photo->path).'.webp'; @endphp
                            <img src="{{ asset(is_file(public_path($thumb)) ? $thumb : $photo->path) }}" loading="lazy" alt="">
                        @else <i data-lucide="boxes"></i> @endif
                    </span>
                    <span class="info"><strong>{{ $model->displayTitle() }}</strong>
                        <small>{{ $categories->get($model->category_id)?->title }} · №{{ $model->id }}</small>
                        @if ($price = $model->offers->min('price'))<span class="stage">от {{ number_format((float) $price, 2, ',', ' ') }} ₽</span>@endif
                    </span>
                    <i data-lucide="chevron-right"></i>
                </a>
            @endforeach
        </div>
        <p class="empty" hidden>Модели не найдены.</p>
    @endif
@endsection
