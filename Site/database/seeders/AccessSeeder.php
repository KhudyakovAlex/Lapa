<?php

namespace Database\Seeders;

use App\Models\Action;
use App\Models\Resource;
use App\Models\ResourceType;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'users' => ['title' => 'Пользователи', 'actions' => ['read' => 'Просмотр', 'update' => 'Изменение']],
            'roles' => ['title' => 'Роли', 'actions' => ['read' => 'Просмотр', 'update' => 'Изменение']],
            'catalog' => ['title' => 'Каталог устройств', 'actions' => ['read' => 'Просмотр', 'update' => 'Изменение']],
        ];

        foreach ($types as $name => $definition) {
            $type = ResourceType::firstOrCreate(
                ['name' => $name],
                [
                    'title' => $definition['title'],
                    'binding_kind' => 'module',
                    'owner_kind' => 'platform',
                    'resource_kind' => 'db_entity',
                ],
            );

            foreach ($definition['actions'] as $action => $title) {
                Action::firstOrCreate(
                    ['resource_type_id' => $type->id, 'name' => $action],
                    ['title' => $title],
                );
            }
        }

        $panelsType = ResourceType::firstOrCreate(
            ['name' => 'ui_panels'],
            [
                'title' => 'Панели',
                'binding_kind' => 'module',
                'owner_kind' => 'platform',
                'resource_kind' => 'ui_panel',
            ],
        );
        $open = Action::firstOrCreate(
            ['resource_type_id' => $panelsType->id, 'name' => 'open'],
            ['title' => 'Открытие'],
        );

        $role = Role::where('is_system', true)->first() ?? Role::create(['title' => 'Администратор', 'is_system' => true]);

        $panels = [
            'users' => 'Пользователи',
            'roles' => 'Роли',
            'catalog' => 'Каталог устройств',
        ];

        foreach ($panels as $key => $title) {
            $panel = Resource::firstOrCreate(
                [
                    'origin_kind' => 'core',
                    'origin_module' => 'pro',
                    'object_type' => 'panel',
                    'object_key' => $key,
                ],
                [
                    'title' => $title,
                    'resource_type_id' => $panelsType->id,
                ],
            );

            RolePermission::firstOrCreate([
                'role_id' => $role->id,
                'resource_type_id' => $panelsType->id,
                'resource_id' => $panel->id,
                'action_id' => $open->id,
            ]);
        }

        foreach (Action::whereHas('type', fn ($q) => $q->where('resource_kind', '!=', 'ui_panel'))->get() as $action) {
            RolePermission::firstOrCreate([
                'role_id' => $role->id,
                'resource_type_id' => $action->resource_type_id,
                'resource_id' => null,
                'action_id' => $action->id,
            ]);
        }

        $admin = User::where('login', 'admin')->first();
        if (! $admin) {
            $admin = User::create([
                'login' => 'admin',
                'name' => 'Администратор',
                'status' => 'active',
                'password' => env('LAPA_ADMIN_PASSWORD') ?: 'admin12345',
            ]);
        }

        if (! $admin->roles()->whereKey($role->id)->exists()) {
            $admin->roles()->attach($role->id);
        }
    }
}
