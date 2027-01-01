<a class="row unit" href="#/pro/instances/{{ $item->id }}">
    <span class="thumb">
        @if ($photo)<img loading="lazy" src="{{ $photo }}" alt="">@else<i data-lucide="package"></i>@endif
    </span>
    <span class="info">
        <strong>{{ $item->model->displayTitle() }}</strong>
        <small>{{ $item::number($item->id) }}</small>
        <span class="stage" data-status="{{ $item->status }}">{{ $item::STAGES[$item->status] }}</span>
        @if ($item->open_issues)<span class="flag">Проблемы · {{ $item->open_issues }}</span>@endif
        @if (isset($location) && $location)<small>{{ $location }}</small>@endif
    </span>
    <i data-lucide="chevron-right"></i>
</a>
