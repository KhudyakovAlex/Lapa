@isset($warehouses)
    <label class="field">{{ $label ?? 'Склад' }}
        <select name="warehouse_id" @disabled($locked ?? false) @required($required ?? false)>
            <option value="">{{ $empty ?? 'Выберите склад' }}</option>
            @foreach ($warehouses as $option)
                <option value="{{ $option->id }}" @selected((string) old('warehouse_id', $warehouseId ?? null) === (string) $option->id)>{{ $option->title }}</option>
            @endforeach
        </select>
    </label>
@endisset
