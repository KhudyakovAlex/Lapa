@php
    $mine = old('_form') === $form;
@endphp
<div class="offer-fields">
    <label class="offer-url">Ссылка на товар
        <input name="url" type="url" required placeholder="https://…" value="{{ $mine ? old('url') : $offer?->url }}">
    </label>
    @if (! $offer)
        <div class="offer-preview" data-endpoint="{{ route('pro.catalog.offers.preview') }}">
            <button type="button" class="btn" hidden>Открыть карточку</button>
            <div class="hint" role="status"></div>
            <details>
                <summary>Вставить текст карточки</summary>
                <textarea rows="3" maxlength="12000" aria-label="Цена и доставка" placeholder="Например, 1 458 ₽, доставка через 2–3 дня"></textarea>
            </details>
        </div>
    @endif
    <label>Магазин
        <select name="shop">
            <option value="">Не указан</option>
            @foreach (\App\Models\DeviceOffer::SHOPS as $value => $label)
                <option value="{{ $value }}" @selected((string) ($mine ? old('shop') : $offer?->shop) === $value)>{{ $label }}</option>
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
</div>
@if ($mine && $errors->any())
    <div class="errors">{{ $errors->first() }}</div>
@endif
