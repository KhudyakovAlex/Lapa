<?php

namespace App\Services;

use App\Models\Resource;
use App\Models\RolePermission;

// Один снимок на чтение страницы. Не переносим права между запросами или транзакциями записи.
final class ProAccess
{
    private array $grants = [];

    private ?array $panels = null;

    public function preload(array $userIds): void
    {
        $missing = array_diff($userIds, array_keys($this->grants));
        if (! $missing) {
            return;
        }

        $rows = RolePermission::query()
            ->join('user_roles', 'user_roles.role_id', 'role_permissions.role_id')
            ->join('resource_types', 'resource_types.id', 'role_permissions.resource_type_id')
            ->join('actions', 'actions.id', 'role_permissions.action_id')
            ->whereIn('user_roles.user_id', $missing)
            ->toBase()->get(['user_roles.user_id', 'resource_types.name as type', 'actions.name as action', 'role_permissions.resource_id']);

        $this->grants += array_fill_keys($missing, []);
        foreach ($rows as $row) {
            $this->grants[$row->user_id][$row->type][$row->action][$row->resource_id ?? '*'] = true;
        }
    }

    public function allows(int $userId, string $type, string $action, ?int $resourceId = null): bool
    {
        $this->preload([$userId]);
        $allowed = $this->grants[$userId][$type][$action] ?? [];

        return isset($allowed['*']) || ($resourceId !== null && isset($allowed[$resourceId]));
    }

    public function panelId(string $module, string $key): ?int
    {
        if ($this->panels === null) {
            $panels = Resource::whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
                ->where('object_type', 'panel')->get(['id', 'origin_module', 'object_key']);
            $this->panels = [];
            foreach ($panels as $panel) {
                $this->panels[$panel->origin_module][$panel->object_key] = $panel->id;
            }
        }

        return $this->panels[$module][$key] ?? null;
    }
}
