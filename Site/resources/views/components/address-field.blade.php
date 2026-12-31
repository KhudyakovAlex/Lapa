@props(['label' => 'Адрес', 'value' => '', 'details' => [], 'editable' => true, 'allowManual' => false])
@php
    $fields = [
        'address_key' => 'key', 'address_version' => 'version', 'address_label' => 'label',
        'unit_type' => 'unit_type', 'unit_number' => 'unit_number', 'entrance' => 'entrance',
        'floor' => 'floor', 'intercom' => 'intercom', 'address_note' => 'address_note',
    ];
@endphp
<div class="field address-field" data-address-field>
    <span>{{ $label }}</span>
    @if ($editable)
        <button type="button" class="address-open" data-address-open aria-haspopup="dialog" title="Изменить адрес">
            <span data-address-value>{{ old('address', $value) ?: 'Выберите здание' }}</span>
            <i data-lucide="pencil"></i>
        </button>
        @foreach ($fields as $name => $key)
            <input type="hidden" name="{{ $name }}" value="{{ old($name, $details[$key] ?? '') }}">
        @endforeach
        <input type="hidden" name="address" value="{{ old('address', $value) }}">
        <small data-address-missing @if (old('address', $value)) hidden @endif>{{ $allowManual ? 'Выберите здание или введите адрес вручную.' : 'Выберите здание из адресной базы.' }}</small>
        <template data-address-editor>
            <dialog class="address-editor" aria-label="Редактирование адреса">
                <div class="ae-heading">
                    <strong>Адрес</strong>
                    <button type="button" data-cancel aria-label="Закрыть">×</button>
                </div>
                <label>Здание <em>обязательно</em>
                    <input type="search" data-query maxlength="200" placeholder="Город, улица, номер дома" autocomplete="off" autofocus>
                </label>
                <div class="ae-status" role="status"></div>
                <div class="ae-results" data-results></div>
                @if ($allowManual)
                    <button type="button" data-manual disabled>Использовать введённый адрес</button>
                @endif
                <div class="ae-extras">
                    <label>Помещение
                        <select name="unit_type">
                            <option value="apartment">Квартира</option>
                            <option value="office">Офис</option>
                        </select>
                    </label>
                    <label>Номер <em>необязательно</em>
                        <input type="text" name="unit_number" maxlength="32" placeholder="Например, 12А">
                    </label>
                </div>
                <div class="ae-extras ae-access">
                    <label>Подъезд<input type="text" name="entrance" maxlength="20"></label>
                    <label>Этаж<input type="text" name="floor" maxlength="16"></label>
                    <label>Домофон<input type="text" name="intercom" maxlength="40" autocomplete="off"></label>
                </div>
                <label>Комментарий<textarea name="address_note" maxlength="500" rows="2" placeholder="Как найти вход"></textarea></label>
                <div class="ae-actions">
                    <button type="button" data-cancel>Отмена</button>
                    <button type="button" data-apply disabled>Применить</button>
                </div>
            </dialog>
        </template>
    @else
        <div>{{ $value }}</div>
    @endif
</div>
