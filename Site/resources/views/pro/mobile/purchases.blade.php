@extends('pro.layout')
@section('content')
    @if ($overview)
        <h1>Мои закупки</h1>
        <div class="list">
            @forelse ($purchases as $purchase)
                <a class="row" href="#/pro/marketplaces/purchases/{{ $purchase->id }}">
                    <span class="info">
                        <small>{{ $shops[$purchase->shop][0] ?? $purchase->shop }} · №{{ $purchase->id }} · {{ $purchase->quantity }} уп.</small>
                        <strong>{{ $purchase->model }}{{ $purchase->archived_at ? ' · В архиве' : '' }}</strong>
                        <small>{{ $purchase->account_name }} @if ($purchase->order_number) · {{ $purchase->order_number }} @endif</small>
                        <span class="stage">{{ $purchase->observed_status ?? $purchase->status ?? 'Нет статуса' }}</span>
                    </span>
                    <i data-lucide="chevron-right"></i>
                </a>
            @empty
                <p class="empty">На этой странице пока нет закупок.</p>
            @endforelse
        </div>
        @include('pro._purchase_pages', ['pages' => $purchases])
    @else
        <p>Для чтения закупок нужны права на каталог и экземпляры.</p>
    @endif
@endsection
