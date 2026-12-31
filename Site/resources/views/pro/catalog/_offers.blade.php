<section id="offers" data-offers data-model-id="{{ $model->id }}">
    <h2 class="model-card-title">Предложения для «{{ $model->title }}» @if ($model->archived_at)<span class="archive-label">В архиве</span>@endif</h2>

    @if ($errors->any() && old('_form'))<p class="errors">{{ $errors->first() }}</p>@endif
    @forelse ($model->offers as $offer)
        @php
            $form = 'offer-'.$offer->id;
        @endphp
        @if ($canUpdate)
            <details class="offer-row" data-offer-id="{{ $offer->id }}" @if (old('_form') === $form) open @endif>
                <summary class="offer-summary">№{{ $offer->id }}
        @else
            <div class="offer-row">
                <div class="offer-summary">
        @endif
                    @if ($shop = $offer->marketplace())
                        @include('pro.catalog._shop_logo')
                    @else
                        <strong>{{ $offer->label() }}</strong>
                    @endif
                    <span>{{ $offer->price === null ? 'Цена не указана' : number_format((float) $offer->price, 2, ',', ' ').' ₽' }}</span>
                    <span class="hint">{{ $offer->deliveryLabel() ?? 'Срок не указан' }}</span>
                    <span title="Рейтинг товара">{{ $offer::ratingLabel($offer->rating) }}</span>
                    <span>Отзывов {{ $offer->reviews_count === null ? '—' : number_format($offer->reviews_count, 0, ',', ' ') }}</span>
                    @if ($offer->sales_count !== null)
                        <span>Продаж {{ number_format($offer->sales_count, 0, ',', ' ') }}</span>
                    @endif
                    @if ($offer->seller || $offer->seller_rating !== null)
                        <span class="offer-seller">Продавец {{ $offer->seller ?? '—' }}
                            @if ($offer->seller_rating !== null)
                                {{ $offer::ratingLabel($offer->seller_rating, $offer->seller_rating_percent) }}
                            @endif
                        </span>
                    @endif
                    <span class="hint">Проверено {{ $offer->checked_on?->format('d.m.Y') ?? '—' }}</span>
                    <a href="{{ $offer->url }}" target="_blank" rel="noopener noreferrer">Открыть товар ↗</a>
        @if ($canUpdate)
                </summary>
                <form id="{{ $form }}" method="post" action="{{ route('pro.catalog.offers.update', $offer) }}">
                    @csrf
                    @method('put')
                    <input type="hidden" name="revision" value="{{ old('_form')===$form ? old('revision') : $offer->revision() }}">
                    <input type="hidden" name="_form" value="{{ $form }}">
                    @include('pro.catalog._offer_fields')
                </form>
                <div class="offer-actions">
                    <button class="btn btn-primary" type="submit" form="{{ $form }}">Сохранить</button>
                    @foreach (['up' => 'Выше', 'down' => 'Ниже'] as $direction => $label)
                        <form class="inline-form" method="post" action="{{ route('pro.catalog.offers.move', $offer) }}">
                            @csrf
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <button class="btn service-action" type="submit" title="{{ $label }}" aria-label="Переместить предложение {{ mb_strtolower($label) }}"
                                @disabled($direction === 'up' ? $loop->parent->first : $loop->parent->last)><i data-lucide="arrow-{{ $direction }}"></i></button>
                        </form>
                    @endforeach
                    <form class="inline-form" method="post" action="{{ route('pro.catalog.offers.destroy', $offer) }}"
                        onsubmit="return confirm('Снять предложение? Если оно последнее, модель с экземплярами или другими связями останется в архиве. Неиспользуемая модель и её фотографии будут удалены вместе с последним предложением.')">
                        @csrf
                        @method('delete')
                        <button class="btn service-action btn-danger" type="submit" title="Удалить предложение" aria-label="Удалить предложение"><i data-lucide="x"></i></button>
                    </form>
                </div>
            </details>
        @else
                </div>
            </div>
        @endif
    @empty
        <p class="hint" data-empty-offers>Предложений пока нет.</p>
    @endforelse

    @if ($canUpdate)
        <div class="offer-create">
            <div class="offer-actions">
                <button type="button" class="btn btn-primary" aria-controls="offer-create"
                    aria-expanded="{{ old('_form') === 'offer-create' ? 'true' : 'false' }}">+ Предложение</button>
            </div>
            <form id="offer-create" method="post" action="{{ route('pro.catalog.offers.store', $model) }}" @if (old('_form') !== 'offer-create') hidden @endif>
                @csrf
                <input type="hidden" name="_form" value="offer-create">
                @include('pro.catalog._offer_fields', ['form' => 'offer-create', 'offer' => null])
                <button class="btn btn-primary" type="submit">Добавить</button>
            </form>
        </div>
    @endif
</section>
