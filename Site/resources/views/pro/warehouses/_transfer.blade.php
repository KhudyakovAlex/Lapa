@if ($canEdit && $item->exists && isset($warehouses))
    @if ($item->destination_id || ($item->warehouse_id && in_array($item->status,$stages,true)))
        <details class="stock-history" @if ($item->destination_id) open @endif>
            <summary>{{ $item->destination_id ? 'В пути между складами' : 'Отправить на другой склад' }}</summary>
            <form method="post" action="{{ $url }}">
                @csrf
                @method('put')
                <input type="hidden" name="origin_id" value="{{ $item->warehouse_id }}">
                <input type="hidden" name="movement" value="{{ $item->destination_id ? 'receive' : 'send' }}">
                @if ($item->destination_id)
                    <input type="hidden" name="destination_id" value="{{ $item->destination_id }}">
                    <p>Получатель · {{ $warehouses->find($item->destination_id)?->title }}</p>
                    <button class="btn">Подтвердить приёмку на складе</button>
                @else
                    <label class="field">Склад назначения
                        <select name="destination_id" required>
                            <option value="">Выберите склад</option>
                            @foreach ($warehouses->where('id','!=',$item->warehouse_id) as $target)
                                <option value="{{ $target->id }}">{{ $target->title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn">Отправить</button>
                @endif
            </form>
        </details>
    @endif
@endif
