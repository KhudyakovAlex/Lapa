<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\ProUserLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspaceLayoutController extends Controller
{
    public const DEFAULTS = ['catalog', 'inventory', 'access'];

    private const PANELS = ['tree', 'models', 'model', 'instances', 'instance', 'issues', 'hubs', 'hub', 'kits', 'kit',
        'marketplaces', 'protocols', 'marketplace-directory', 'hub-models', 'hub-model', 'firmware-versions',
        'warehouses', 'warehouse', 'employees', 'employee', 'orders', 'order',
        'offers', 'category', 'users', 'user', 'roles', 'role', 'dashboard', 'map'];

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'personal' => ProUserLayout::where('user_id', $request->user()->id)->orderBy('name')->get(['id', 'name', 'state']),
            'defaults' => DB::table('pro_default_layouts')->pluck('state', 'key')
                ->map(fn ($state) => $state === null ? null : json_decode($state, true)),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:120']])['name'];
        $state = $this->validateState($request);
        $layout = ProUserLayout::firstOrCreate(['user_id' => $request->user()->id, 'name' => $name], ['state' => $state]);

        if (! $layout->wasRecentlyCreated && $layout->state != $state) {
            return response()->json(['message' => 'У вас уже есть раскладка с таким названием.'], 409);
        }

        return response()->json($layout->only(['id', 'name', 'state']), $layout->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, ProUserLayout $layout): JsonResponse
    {
        abort_unless($layout->user_id === $request->user()->id, 404);
        $layout->update(['state' => $this->validateState($request)]);

        return response()->json($layout->only(['id', 'name', 'state']));
    }

    public function destroy(Request $request, ProUserLayout $layout): Response
    {
        abort_unless($layout->user_id === $request->user()->id, 404);
        $layout->delete();

        return response()->noContent();
    }

    public function updateDefault(Request $request, string $preset): Response
    {
        abort_unless($request->user()->isAdmin(), 403);
        $state = $this->validateState($request);
        DB::table('pro_default_layouts')->where('key', $preset)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR)]);

        return response()->noContent();
    }

    private function validateState(Request $request): array
    {
        $panels = 'array:'.implode(',', self::PANELS);
        $request->validate([
            'state' => ['required', 'array:layout,urls'],
            'state.layout' => ['required', 'array:grid,panels,activeGroup,floatingGroups,edgeGroups'],
            'state.layout.grid' => ['required', 'array'],
            'state.layout.grid.root' => ['required', 'array'],
            'state.layout.grid.root.type' => ['required', 'in:branch'],
            'state.layout.grid.root.data' => ['required', 'array'],
            'state.layout.grid.width' => ['required', 'numeric', 'min:0'],
            'state.layout.grid.height' => ['required', 'numeric', 'min:0'],
            'state.layout.grid.orientation' => ['required', 'in:HORIZONTAL,VERTICAL'],
            'state.layout.panels' => ['required', $panels],
            'state.layout.panels.*.contentComponent' => ['required', Rule::in(self::PANELS)],
            'state.urls' => ['required', $panels],
            'state.urls.*' => ['required', 'string', 'max:4096', 'regex:~^/pro(?:$|[/?\#])~'],
        ]);

        $state = $request->input('state');
        if (array_diff_key($state['layout']['panels'], $state['urls']) || strlen(json_encode($state)) > 65536) {
            throw ValidationException::withMessages(['state' => 'Не удалось сохранить состав панелей.']);
        }

        return $state;
    }
}
