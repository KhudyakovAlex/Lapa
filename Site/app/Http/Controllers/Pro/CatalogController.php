<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use Illuminate\Database\Eloquent\Collection;

class CatalogController extends Controller
{
    public function index()
    {
        $roots = CatalogCategory::tree();

        $prepareTree = function (Collection $nodes) use (&$prepareTree): int {
            $total = 0;
            $count = $nodes->count();
            foreach ($nodes->values() as $index => $node) {
                $node->canMoveUp = $index > 0;
                $node->canMoveDown = $index < $count - 1;

                $node->modelCount = $node->models_count + $prepareTree($node->children);
                $total += $node->modelCount;
            }

            return $total;
        };
        $total = $prepareTree($roots);

        return view('pro.catalog.index', compact('roots', 'total'));
    }
}
