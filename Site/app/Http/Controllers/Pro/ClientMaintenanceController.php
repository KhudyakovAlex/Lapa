<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Services\ClientMaintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientMaintenanceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $request->validate(['enabled' => ['required', 'boolean']]);
        abort_unless(ClientMaintenance::set($request->boolean('enabled')), 500);

        return response()->json(['enabled' => ClientMaintenance::enabled()]);
    }
}
