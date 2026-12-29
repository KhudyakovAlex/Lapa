<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogCategory extends Model
{
    protected $fillable = ['title', 'parent_id', 'sort_order'];

    /**
     * @return Collection<int, self>
     */
    public static function tree(bool $withModelsExists = false): Collection
    {
        $all = static::query()
            ->when($withModelsExists, fn ($query) => $query->withExists('models'))
            ->orderBy('sort_order')->orderBy('id')->get();
        $roots = $all->whereNull('parent_id')->values();

        $attach = function (Collection $nodes) use ($all, &$attach): void {
            foreach ($nodes as $node) {
                $children = $all->where('parent_id', $node->id)->values();
                $node->setRelation('children', $children);
                $attach($children);
            }
        };
        $attach($roots);

        return $roots;
    }

    /**
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        foreach ($this->children()->get() as $child) {
            $ids = array_merge($ids, $child->descendantIds());
        }

        return $ids;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function models(): HasMany
    {
        return $this->hasMany(DeviceModel::class, 'category_id')->orderBy('sort_order')->orderBy('id');
    }

    public function isInside(self $other): bool
    {
        return $this->id === $other->id || ($this->parent_id !== null && $this->parent?->isInside($other));
    }
}
