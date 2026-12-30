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
        $groups = $all->groupBy('parent_id');
        foreach ($all as $node) {
            $node->setRelation('children', $groups->get($node->id) ?? new Collection);
        }

        return $all->whereNull('parent_id')->values();
    }

    /**
     * @return array<int, int>
     */
    public function descendantIds(Collection $categories): array
    {
        $groups = $categories->groupBy('parent_id');
        $ids = [];
        $pending = [$this->id];
        while ($pending) {
            $id = array_pop($pending);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = $id;
            foreach ($groups->get($id, []) as $child) {
                $pending[] = $child->id;
            }
        }

        return array_values($ids);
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
