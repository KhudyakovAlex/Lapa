@if ($photoUrl)
    <span class="thumb-wrap">
        <img class="model-thumb" src="{{ $photoUrl }}" alt="" loading="lazy">
        <span class="thumb-pop"><img src="{{ $photoUrl }}" alt="" loading="lazy"></span>
    </span>
@endif
