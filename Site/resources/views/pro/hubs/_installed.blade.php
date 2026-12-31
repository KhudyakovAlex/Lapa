<a data-open-panel="instance" href="{{ route('pro.instances.show', $part) }}">{{ $part::number($part->id) }}</a>
@if ($canEdit)
    <form class="inline-form" method="post" action="{{ route('pro.hubs.parts.destroy', [$hub, $part]) }}">
        @csrf
        @method('delete')
        <button class="btn" aria-label="Снять {{ $part::number($part->id) }}">Снять</button>
    </form>
@endif
