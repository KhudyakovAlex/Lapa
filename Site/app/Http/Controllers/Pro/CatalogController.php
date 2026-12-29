<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use Illuminate\Database\Eloquent\Collection;

class CatalogController extends Controller
{
    public function index()
    {
        $roots = CatalogCategory::tree(withModelsExists: true);

        $flagCategories = function (Collection $nodes) use (&$flagCategories): void {
            $count = $nodes->count();
            foreach ($nodes->values() as $index => $node) {
                $node->canMoveUp = $index > 0;
                $node->canMoveDown = $index < $count - 1;

                $flagCategories($node->children);
            }
        };
        $flagCategories($roots);

        return view('pro.catalog.index', compact('roots'));
    }
}
