<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use Illuminate\Http\Request;

class CatalogCategoryController extends Controller
{
    public function create(Request $request)
    {
        $options = $this->options(CatalogCategory::orderBy('sort_order')->orderBy('id')->get());

        return view('pro.catalog.category_form', [
            'category' => new CatalogCategory,
            'options' => $options,
            'selectedParent' => $request->integer('parent_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:catalog_categories,id'],
        ]);
        $data['sort_order'] = $this->nextSortOrder($data['parent_id'] ?? null);

        CatalogCategory::create($data);

        return redirect()->route('pro.catalog.index')->with('status', 'Категория создана.');
    }

    public function edit(CatalogCategory $category)
    {
        $all = CatalogCategory::orderBy('sort_order')->orderBy('id')->get();
        $excluded = $this->descendantIds($category, $all);
        $options = $this->options($all->reject(fn ($item) => in_array($item->id, $excluded, true))->values());

        return view('pro.catalog.category_form', [
            'category' => $category,
            'options' => $options,
            'selectedParent' => $category->parent_id,
        ]);
    }

    public function update(Request $request, CatalogCategory $category)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:catalog_categories,id'],
        ]);

        if (! empty($data['parent_id'])) {
            $parent = CatalogCategory::findOrFail($data['parent_id']);
            if ($parent->isInside($category)) {
                return back()->withInput()->withErrors(['parent_id' => 'Нельзя вложить категорию в саму себя или её потомка.']);
            }
        }

        if (($data['parent_id'] ?? null) != $category->parent_id) {
            $data['sort_order'] = $this->nextSortOrder($data['parent_id'] ?? null);
        }

        $category->update($data);

        return redirect()->route('pro.catalog.index')->with('status', 'Категория сохранена.');
    }

    public function move(Request $request, CatalogCategory $category)
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        $siblings = CatalogCategory::query()
            ->where('parent_id', $category->parent_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $this->swap($siblings, $category->id, $data['direction']);

        return back();
    }

    public function destroy(CatalogCategory $category)
    {
        if ($category->children()->exists() || $category->models()->exists()) {
            return back()->with('error', 'Нельзя удалить непустую категорию.');
        }

        $category->delete();

        return redirect()->route('pro.catalog.index')->with('status', 'Категория удалена.');
    }

    private function nextSortOrder(?int $parentId): int
    {
        return (int) CatalogCategory::query()
            ->where('parent_id', $parentId)
            ->max('sort_order') + 1;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CatalogCategory>  $siblings
     */
    private function swap($siblings, int $id, string $direction): void
    {
        $index = $siblings->search(fn (CatalogCategory $item) => $item->id === $id);
        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if ($index === false || $target < 0 || $target >= $siblings->count()) {
            return;
        }

        $items = $siblings->all();
        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
        foreach ($items as $position => $item) {
            if ($item->sort_order !== $position + 1) {
                $item->update(['sort_order' => $position + 1]);
            }
        }
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    private function options($categories, ?int $parentId = null, int $depth = 0): array
    {
        $options = [];
        $level = $parentId === null
            ? $categories->whereNull('parent_id')
            : $categories->where('parent_id', $parentId);
        foreach ($level as $category) {
            $options[] = ['id' => $category->id, 'label' => str_repeat('— ', $depth).$category->title];
            $options = array_merge($options, $this->options($categories, $category->id, $depth + 1));
        }

        return $options;
    }

    /**
     * @return array<int, int>
     */
    private function descendantIds(CatalogCategory $category, $all): array
    {
        $ids = [$category->id];
        foreach ($all->where('parent_id', $category->id) as $child) {
            $ids = array_merge($ids, $this->descendantIds($child, $all));
        }

        return $ids;
    }
}
