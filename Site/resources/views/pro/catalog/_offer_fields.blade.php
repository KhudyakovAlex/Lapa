@php
    $mine = old('_form') === $form;
    $today = now('Europe/Moscow')->toDateString();
@endphp
<div class="offer-fields">
    <label class="offer-url">Ссылка на товар
        <input name="url" type="url" required placeholder="https://…" value="{{ $mine ? old('url') : $offer?->url }}">
    </label>
    <div class="offer-preview" data-endpoint="{{ route('pro.catalog.offers.preview') }}">
        <button type="button" class="btn service-action" title="{{ $offer ? 'Обновить из карточки' : 'Открыть карточку' }}"
            aria-label="{{ $offer ? 'Обновить из карточки' : 'Открыть карточку' }}" @if (! $offer) hidden @endif><i data-lucide="refresh-cw"></i></button>
        <div class="hint" role="status"></div>
        <details>
            <summary>Вставить текст карточки</summary>
            <textarea rows="3" maxlength="12000" aria-label="Текст карточки" placeholder="1 458 ₽, доставка через 2–3 дня, 4,8 ★ · 125 отзывов"></textarea>
        </details>
    </div>
    <label>Магазин
        <select name="shop">
            <option value="">Не указан</option>
            @foreach (app(\App\Services\MarketplaceDirectory::class)->entries as $entry)
                <option value="{{ $entry->code }}" @selected((string) ($mine ? old('shop') : $offer?->shop) === $entry->code)>{{ $entry->short_title ?? $entry->title }}</option>
            @endforeach
        </select>
    </label>
    <label>Цена за штуку, ₽
        <input name="price" type="text" inputmode="decimal" value="{{ $mine ? old('price') : $offer?->price }}">
    </label>
    <label>Доставка от, дней
        <input name="delivery_from" type="number" min="0" max="3650" value="{{ $mine ? old('delivery_from') : $offer?->delivery_from }}">
    </label>
    <label>Доставка до, дней
        <input name="delivery_to" type="number" min="0" max="3650" value="{{ $mine ? old('delivery_to') : $offer?->delivery_to }}">
    </label>
    <label>Рейтинг товара, ★ из 5
        <input name="rating" inputmode="decimal" value="{{ $mine ? old('rating') : $offer?->rating }}">
    </label>
    <label>Количество отзывов
        <input name="reviews_count" inputmode="numeric" value="{{ $mine ? old('reviews_count') : $offer?->reviews_count }}">
    </label>
    <label>Продавец
        <input name="seller" maxlength="255" value="{{ $mine ? old('seller') : $offer?->seller }}">
    </label>
    <label>Рейтинг продавца
        <span class="seller-score">
            <input name="seller_rating" inputmode="decimal" value="{{ $mine ? old('seller_rating') : $offer?->seller_rating }}">
            <select name="seller_rating_percent" aria-label="Шкала рейтинга продавца">
                <option value="0">★ из 5</option>
                <option value="1" @selected($mine ? old('seller_rating_percent') : $offer?->seller_rating_percent)>%</option>
            </select>
        </span>
    </label>
    <label>Количество продаж
        <input name="sales_count" inputmode="numeric" value="{{ $mine ? old('sales_count') : $offer?->sales_count }}">
    </label>
    <label>Дата проверки
        <input name="checked_on" type="date" max="{{ $today }}" value="{{ $mine ? old('checked_on') : ($offer ? $offer->checked_on?->toDateString() : $today) }}">
    </label>
</div>
@if ($mine && $errors->any())
    <div class="errors">{{ $errors->first() }}</div>
@endif
