<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\ProUserLayout;
use App\Services\ProNavigation;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        if ($request->routeIs('pro.app')) {
            $actor = $request->user();
            $sections = ProNavigation::forUser($actor);
            $stock = isset($sections['inventory']['instances']);
            $purchases = $stock && isset($sections['inventory']['marketplaces']) && $actor->hasPermission('catalog', 'read');

            return response()->view('pro.mobile.sections', compact('actor', 'sections', 'stock', 'purchases'))
                ->header('Cache-Control', 'private, no-store');
        }

        $layouts = $request->header('X-Pro-Panel') ? null : ProUserLayout::forWorkspace($request->user());

        return response()->view('pro.dashboard', compact('layouts'))->header('Cache-Control', 'private, no-store');
    }
}
