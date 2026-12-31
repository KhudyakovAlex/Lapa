<?php

namespace Database\Seeders;

use App\Models\CatalogCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HubPartSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $root = $this->category('root', 'Комплектующие хаба');
            foreach ([
                'case' => 'Корпуса', 'board' => 'Платы', 'zigbee' => 'Zigbee-стики',
                'power' => 'Блоки питания', 'sd' => 'SD-карты',
            ] as $key => $title) {
                $this->category($key, $title, $root->id);
            }
        });
    }

    private function category(string $key, string $title, ?int $parentId = null): CatalogCategory
    {
        $siblings = CatalogCategory::where('parent_id', $parentId);
        $category = (clone $siblings)->firstOrNew(['title' => $title, 'parent_id' => $parentId]);
        if (! $category->exists) {
            $category->sort_order = (int) $siblings->max('sort_order') + 1;
        }
        $category->hub_part_key = $key;
        $category->save();

        return $category;
    }
}
