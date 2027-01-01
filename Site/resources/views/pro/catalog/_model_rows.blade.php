{{-- Только строки таблицы. Формы и данные сессии не входят в общий кеш. --}}
@php $shopLogos = []; @endphp
@forelse ($models as $model)
    <tr data-segment="{{ $model->segment }}" data-archive="{{ $model->archived_at ? 'archived' : 'active' }}" @if ($selectedModel && $selectedModel->id === $model->id) class="selected" @endif>
        <td>
            @if ($photo = $model->photos->first())
                @php
                    $photoUrl = asset($photo->path);
                    $thumb = basename($photo->path).'.webp';
                    $thumbUrl = isset($thumbnails[$thumb]) ? asset('build/catalog/'.$thumb) : $photoUrl;
                @endphp
                <span class="thumb-wrap">
                    <img class="model-thumb" src="{{ $thumbUrl }}" alt="" loading="lazy" decoding="async">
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
        @php $protocolLabel = $model->protocol === 'none' ? '' : $model->protocolLabel(); @endphp
        <td class="protocol-cell" data-value="{{ $protocolLabel }}">
            @if ($model->protocol !== 'none' && ($logo = $model->protocolEntry?->logo))
                <img class="catalog-logo" src="{{ asset('logos/'.$logo) }}"
                    alt="{{ $protocolLabel }}" title="{{ $protocolLabel }}">
            @elseif ($model->protocol !== 'none')
                {{ $protocolLabel }}
            @endif
        </td>
        <td data-value="{{ array_search($model->segment, array_keys($model::SEGMENTS), true) }}">
            <span class="badge segment-{{ $model->segment }}">{{ $model::SEGMENTS[$model->segment] }}</span>
        </td>
        @php
            $offerCount = $model->offers->count();
            ['minPrice' => $minPrice, 'minDays' => $minDays, 'rating' => $rating,
                'reviewCount' => $reviewCount, 'knownReviews' => $knownReviews, 'links' => $links] = $model->offerSummary();
        @endphp
        <td class="offer-stat" data-value="{{ $offerCount }}">
            @foreach ($links as $shop => $url)
                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer">
                    {!! $shopLogos[$shop] ??= view('pro.catalog._shop_logo', compact('shop'))->render() !!}
                </a>
            @endforeach
            <span class="offer-count">{{ $offerCount }}</span>
        </td>
        <td class="offer-stat" data-value="{{ $minPrice }}">{{ $minPrice === null ? '—' : number_format((float) $minPrice, 2, ',', ' ').' ₽' }}</td>
        <td class="offer-stat" data-value="{{ $minDays }}">{{ $minDays === null ? '—' : $minDays.' дн.' }}</td>
        <td class="offer-stat" data-value="{{ $rating }}">{{ \App\Models\DeviceOffer::ratingLabel($rating) }}</td>
        <td class="offer-stat" data-value="{{ $reviewCount }}" title="Известно для {{ $knownReviews }} из {{ $offerCount }} предложений">{{ $reviewCount === null ? '—' : number_format($reviewCount, 0, ',', ' ') }}</td>
        <td class="nowrap" @if ($canUpdate)
            data-move="{{ route('pro.catalog.models.move', $model) }}"
            data-delete="{{ route('pro.catalog.models.destroy', $model) }}"
            @if (! $model->canMoveUp) data-first @endif
            @if (! $model->canMoveDown) data-last @endif
        @endif></td>
    </tr>
@empty
    <tr><td colspan="10" class="hint">Моделей пока нет.</td></tr>
@endforelse
