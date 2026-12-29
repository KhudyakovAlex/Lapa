<section id="offers" data-offers data-model-id="{{ $model->id }}">
    <h2 class="model-card-title">Предложения для «{{ $model->title }}»</h2>

    @forelse ($model->offers as $offer)
        @php
            $form = 'offer-'.$offer->id;
        @endphp
        @if ($canUpdate)
            <details class="offer-row" data-offer-id="{{ $offer->id }}" @if (old('_form') === $form) open @endif>
                <summary class="offer-summary">
        @else
            <div class="offer-row">
                <div class="offer-summary">
        @endif
                    <strong>{{ $offer->label() }}</strong>
                    <span>{{ $offer->price === null ? 'Цена не указана' : number_format((float) $offer->price, 2, ',', ' ').' ₽' }}</span>
                    <span class="hint">{{ $offer->deliveryLabel() ?? 'Срок не указан' }}</span>
                    <a href="{{ $offer->url }}" target="_blank" rel="noopener noreferrer">Открыть товар ↗</a>
        @if ($canUpdate)
                </summary>
                <form id="{{ $form }}" method="post" action="{{ route('pro.catalog.offers.update', $offer) }}">
                    @csrf
                    @method('put')
                    <input type="hidden" name="_form" value="{{ $form }}">
                    @include('pro.catalog._offer_fields')
                </form>
                <div class="offer-actions">
                    <button class="btn btn-primary" type="submit" form="{{ $form }}">Сохранить</button>
                    @foreach (['up' => 'Выше', 'down' => 'Ниже'] as $direction => $label)
                        <form class="inline-form" method="post" action="{{ route('pro.catalog.offers.move', $offer) }}">
                            @csrf
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <button class="btn" type="submit" @disabled($direction === 'up' ? $loop->parent->first : $loop->parent->last)>{{ $label }}</button>
                        </form>
                    @endforeach
                    <form class="inline-form" method="post" action="{{ route('pro.catalog.offers.destroy', $offer) }}"
                        onsubmit="return confirm('Удалить предложение?')">
                        @csrf
                        @method('delete')
                        <button class="btn btn-danger" type="submit">Удалить</button>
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
