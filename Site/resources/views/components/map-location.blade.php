@props(['record', 'kind', 'label', 'placementLabel', 'canEdit', 'allowManual' => false])
<x-address-field :label="$label" :value="$record->address" :details="$record->address_details" :editable="$canEdit" :allow-manual="$allowManual" />
<details class="warehouse-coordinates" @if ($errors->hasAny(['latitude', 'longitude'])) open @endif>
    <summary>Дополнительно</summary>
    <div class="two-col">
        <label class="field">Широта
            <input type="number" step="any" name="latitude" min="-85.051128" max="85.051128" @required(! $allowManual) value="{{ old('latitude', $record->latitude) }}">
        </label>
        <label class="field">Долгота
            <input type="number" step="any" name="longitude" min="-180" max="180" @required(! $allowManual) value="{{ old('longitude', $record->longitude) }}">
        </label>
    </div>
</details>
@if ($canEdit && Route::has('pro.map'))
    <div class="warehouse-placement">
        <button type="button" data-place-{{ $kind }} aria-pressed="false" aria-label="{{ $placementLabel }}"
            title="Перетащите на карту или нажмите и выберите точку">
            <i data-lucide="map-pin"></i>
        </button>
        <span class="hint">Перетащите булавку на карту или нажмите на неё и выберите точку.</span>
    </div>
@endif
