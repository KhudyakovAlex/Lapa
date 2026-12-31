@if ($pages->hasPages())
    <div class="market-row">
        @if ($pages->previousPageUrl()) <a class="btn" href="{{ $pages->previousPageUrl() }}">Назад</a> @endif
        <span class="hint">Страница {{ $pages->currentPage() }}</span>
        @if ($pages->nextPageUrl()) <a class="btn" href="{{ $pages->nextPageUrl() }}">Далее</a> @endif
    </div>
@endif
