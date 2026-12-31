@php($entry = app(\App\Services\MarketplaceDirectory::class)->entries->get($shop))
@if ($entry?->logo)
    <img class="catalog-logo" src="{{ asset('logos/'.$entry->logo) }}" alt="{{ $entry->title }}" title="{{ $entry->title }}">
@elseif ($entry && empty($logoOnly))
    <span>{{ $entry->short_title ?? $entry->title }}</span>
@endif
