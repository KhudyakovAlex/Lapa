<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Action;
use App\Models\Resource;
use App\Models\ResourceType;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::withCount(['users', 'permissions'])->orderByDesc('is_system')->orderBy('title')->get();

        return view('pro.roles.index', compact('roles'));
    }

    public function create()
    {
        return view('pro.roles.form', [
            'role' => new Role,
            'resourceTypes' => collect(),
            'panels' => collect(),
            'granted' => [],
            'grantedPanels' => [],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $role = Role::create(['title' => $data['title'], 'is_system' => false]);

        return redirect()->route('pro.roles.edit', $role)->with('status', 'Роль создана.');
    }

    public function edit(Role $role)
    {
        $role->load('permissions');
        $resourceTypes = ResourceType::with(['actions' => fn ($q) => $q->orderBy('title')])
            ->where('resource_kind', '!=', 'ui_panel')
            ->orderBy('title')
            ->get();
        $panels = Resource::with('type')
            ->whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
            ->orderBy('title')
            ->get();
        $granted = $role->permissions->whereNull('resource_id')->pluck('action_id')->all();
        $grantedPanels = $role->permissions->whereNotNull('resource_id')->pluck('resource_id')->all();

        return view('pro.roles.form', compact('role', 'resourceTypes', 'panels', 'granted', 'grantedPanels'));
    }

    public function update(Request $request, Role $role)
    {
        if ($role->is_system) {
            abort(403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'permissions' => ['bail', 'nullable', 'array', 'exists:actions,id'],
            'permissions.*' => ['integer'],
            'panels' => ['bail', 'nullable', 'array', 'exists:resources,id'],
            'panels.*' => ['integer'],
        ]);

        DB::transaction(function () use ($role, $data) {
            $role = Role::lockForUpdate()->findOrFail($role->id);
            $role->update(['title' => $data['title']]);

            $actionIds = $data['permissions'] ?? [];
            $actions = Action::whereIn('id', $actionIds)
                ->whereHas('type', fn ($q) => $q->where('resource_kind', '!=', 'ui_panel'))
                ->get();

            $panelIds = $data['panels'] ?? [];
            $panels = Resource::whereIn('id', $panelIds)
                ->whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
                ->get();
            $panelOpen = Action::where('name', 'open')
                ->whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
                ->first();

            $role->permissions()->delete();
            $rows = [];
            $now = now();
            foreach ($actions as $action) {
                $rows[] = [
                    'role_id' => $role->id,
                    'resource_type_id' => $action->resource_type_id,
                    'resource_id' => null,
                    'action_id' => $action->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($panelOpen) {
                foreach ($panels as $panel) {
                    $rows[] = [
                        'role_id' => $role->id,
                        'resource_type_id' => $panelOpen->resource_type_id,
                        'resource_id' => $panel->id,
                        'action_id' => $panelOpen->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            RolePermission::insert($rows);
        });

        return redirect()->route('pro.roles.edit', $role)->with('status', 'Роль сохранена.');
    }

    public function destroy(Role $role)
    {
        if ($role->is_system) {
            abort(403);
        }

        $role->delete();

        return redirect()->route('pro.roles.index')->with('status', 'Роль удалена.');
    }
}
