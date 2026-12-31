{{-- Один скомпилированный шаблон на всё дерево, без повторного открытия файла для каждого узла. --}}
@php
    $renderCategory = function ($category) use (&$renderCategory, $canUpdate) {
        $hasContent = $category->children->isNotEmpty();
@endphp
<details class="tree-cat {{ $hasContent ? '' : 'tree-leaf' }}" data-category="{{ $category->id }}">
    <summary>
        <a data-open-panel="models" class="cat-title" href="{{ route('pro.catalog.models.index', ['category' => $category->id]) }}">{{ $category->title }} ({{ $category->modelCount }})</a>
        @if (($canUpdate ?? false) && ! $category->hub_part_key)
            <button type="button" class="btn service-action category-menu" popovertarget="category-actions-{{ $category->id }}"
                title="Действия с категорией" aria-label="Действия с категорией «{{ $category->title }}»"><i data-lucide="ellipsis"></i></button>
        @endif
    </summary>
    <div class="cat-body">
        @php
            foreach ($category->children as $child) {
                $renderCategory($child);
            }
        @endphp
    </div>
</details>
@if (($canUpdate ?? false) && ! $category->hub_part_key)
    <div class="category-actions" id="category-actions-{{ $category->id }}" popover>
        <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.move', $category) }}">
            @csrf
            <input type="hidden" name="direction" value="up">
            <button class="btn service-action" type="submit" title="Переместить выше" aria-label="Переместить категорию выше" @disabled(! $category->canMoveUp)><i data-lucide="arrow-up"></i></button>
        </form>
        <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.move', $category) }}">
            @csrf
            <input type="hidden" name="direction" value="down">
            <button class="btn service-action" type="submit" title="Переместить ниже" aria-label="Переместить категорию ниже" @disabled(! $category->canMoveDown)><i data-lucide="arrow-down"></i></button>
        </form>
        <a data-open-panel="category" class="btn service-action" href="{{ route('pro.catalog.categories.create', ['parent_id' => $category->id]) }}"
            title="Добавить подкатегорию" aria-label="Добавить подкатегорию"><i data-lucide="folder-plus"></i></a>
        <a data-open-panel="category" class="btn service-action" href="{{ route('pro.catalog.categories.edit', $category) }}"
            title="Редактировать" aria-label="Редактировать категорию"><i data-lucide="pencil"></i></a>
        @if (! $hasContent && ! $category->modelCount)
            <form class="inline-form" method="post" action="{{ route('pro.catalog.categories.destroy', $category) }}"
                onsubmit="return confirm('Удалить категорию?')">
                @csrf
                @method('delete')
                <button class="btn service-action btn-danger" type="submit" title="Удалить категорию" aria-label="Удалить категорию"><i data-lucide="x"></i></button>
            </form>
        @endif
    </div>
@endif
@php
    };
    foreach ($roots as $root) {
        $renderCategory($root);
    }
@endphp
