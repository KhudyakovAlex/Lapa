@php $hasContent = $category->children->isNotEmpty(); @endphp
<details class="tree-cat {{ $hasContent ? '' : 'tree-leaf' }}" data-category="{{ $category->id }}" open>
    <summary>
        <a data-open-panel="models" class="cat-title" href="{{ route('pro.catalog.models.index', ['category' => $category->id]) }}">{{ $category->title }}</a>
        @if ($canUpdate ?? false)
            <button type="button" class="btn category-menu" popovertarget="category-actions-{{ $category->id }}"
                aria-label="Действия с категорией «{{ $category->title }}»">⋯</button>
        @endif
    </summary>
    @if ($canUpdate ?? false)
        <div class="category-actions" id="category-actions-{{ $category->id }}" popover>
            <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.move', $category) }}">
                @csrf
                <input type="hidden" name="direction" value="up">
                <button class="btn" type="submit" @disabled(! $category->canMoveUp)>Переместить выше</button>
            </form>
            <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.move', $category) }}">
                @csrf
                <input type="hidden" name="direction" value="down">
                <button class="btn" type="submit" @disabled(! $category->canMoveDown)>Переместить ниже</button>
            </form>
            <a data-open-panel="category" class="btn" href="{{ route('pro.catalog.categories.create', ['parent_id' => $category->id]) }}">Добавить подкатегорию</a>
            <a data-open-panel="category" class="btn" href="{{ route('pro.catalog.categories.edit', $category) }}">Редактировать</a>
            @if (! $hasContent && ! $category->models_exists)
                <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.destroy', $category) }}"
                    onsubmit="return confirm('Удалить категорию?')">
                    @csrf
                    @method('delete')
                    <button class="btn btn-danger" type="submit">Удалить</button>
                </form>
            @endif
        </div>
    @endif

    <div class="cat-body">
        @foreach ($category->children as $child)
            @include('pro.catalog._category', ['category' => $child])
        @endforeach
    </div>
</details>
