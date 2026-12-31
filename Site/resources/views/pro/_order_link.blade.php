@if ($link = $purchase->orderLink())
    <p>
        <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer"
           title="Аккаунт «{{ $purchase->account_name }}»"
           @isset($link['connection']) data-wb-line="{{ $purchase->line_key }}" data-wb-account="{{ $link['connection'] }}" @endisset>{{ $link['label'] }} ↗</a>
        @isset($link['connection'])
            <span class="hint" role="status" data-wb-notice>Без расширения откроется список доставок.</span>
        @endisset
    </p>
@endif
