@if ($purchase->automatic)
    <p class="hint">Партия создана автоматически. Дата первого события — день обнаружения заказа.</p>
@endif
@if ($purchase->excluded_count)
    <p>Отменено или возвращено — {{ $purchase->excluded_count }} шт. Осталось {{ $purchase->quantity * $purchase->units_per_pack - $purchase->excluded_count }} шт. на {{ number_format($purchase->activeAmount(), 2, ',', ' ') }} ₽.</p>
@endif
@php $differences = $purchase->differences(); @endphp
@if ($differences)
    <h3>Проверить расхождения</h3>
    <p data-result="warning">{{ implode(' ', $differences) }}</p>
    @if (isset($differences['quantity']) || isset($differences['cancelled']))
        <p>Сверьте заказ. Ниже можно отменить выбранные ожидаемые экземпляры или оформить возврат принятых. Меняется только учёт Лапы.</p>
    @endif
    @if ($canUpdate && isset($differences['amount']))
        @if (!$purchase->canReprice())
            <p class="hint">Состав партии изменился или требует проверки. Сумму с площадки нельзя распределить по исходной партии.</p>
        @endif
        <div class="market-row">
            @foreach ([0 => 'Оставить прежнюю сумму', 1 => 'Применить сумму ко всей партии'] as $accept => $label)
                @continue($accept && !$purchase->canReprice())
                <form method="post" action="{{ route('pro.marketplaces.amount', $purchase) }}">
                    @csrf
                    <input type="hidden" name="review_revision" value="{{ $purchase->review_revision }}">
                    <input type="hidden" name="accept" value="{{ $accept }}">
                    <button class="btn">{{ $label }}</button>
                </form>
            @endforeach
        </div>
    @endif
@endif
@if ($amountEvents->isNotEmpty())
    <details>
        <summary>Проверки стоимости</summary>
        @foreach ($amountEvents as $event)
            <p class="hint">{{ $event->created_at }} UTC · {{ $event->actor }} · В учёте {{ $event->previous_amount }} ₽, на площадке {{ $event->observed_amount }} ₽ · {{ $event->accepted ? 'Пересчитано' : 'Без изменений' }}</p>
        @endforeach
    </details>
@endif
@if ($canUpdate && $rule)
    <details @if ($rule['trusted']) open @endif>
        <summary>Повторные заказы · {{ $rule['trusted'] ? ($rule['eligible'] ? 'автосоздание включено' : 'автосоздание приостановлено') : 'вручную' }}</summary>
        @if (!$rule['eligible'])
            <p>Нет однозначного совпадения с каталогом или прошлыми партиями. Проверьте вариант и комплектность вручную.</p>
        @else
            <p>Только для «{{ $purchase->account_name }}» при совпадении артикула, варианта, продавца и названия. По {{ $purchase->units_per_pack }} шт. в упаковке.</p>
            <p class="hint">Синхронизация и «Искать новые» добавят все подходящие активные заказы, включая ранее пропущенные. В этом браузере игнорируемые товары пропускаются. Отключение сохранит созданные экземпляры.</p>
        @endif
        @if ($rule['trusted'] || $rule['eligible'])
            <form method="post" action="{{ route('pro.marketplaces.repeats', $purchase) }}">
                @csrf
                <input type="hidden" name="source" value="{{ $rule['source'] }}">
                <input type="hidden" name="enabled" value="{{ $rule['trusted'] ? 0 : 1 }}">
                <button class="btn">{{ $rule['trusted'] ? 'Отключить автосоздание' : 'Разрешить автосоздание для этого товара' }}</button>
            </form>
        @endif
    </details>
@endif
