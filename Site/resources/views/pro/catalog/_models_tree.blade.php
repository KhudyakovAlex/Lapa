<li>
    <a class="{{ (int) request('category') === $category->id ? 'active' : '' }}"
        href="{{ route('pro.catalog.models.index', ['category' => $category->id]) }}">{{ $category->title }}</a>
    @if ($category->children->isNotEmpty())
        <ul>
            @foreach ($category->children as $child)
                @include('pro.catalog._models_tree', ['category' => $child])
            @endforeach
        </ul>
    @endif
</li>
