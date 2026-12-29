<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\Resource;
use App\Models\ResourceType;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permissions_on_type_and_specific_resource(): void
    {
        $type = ResourceType::create([
            'name' => 'orders',
            'title' => 'Заказы',
            'binding_kind' => 'module',
            'owner_kind' => 'platform',
            'resource_kind' => 'db_entity',
        ]);
        $read = Action::create(['name' => 'read', 'title' => 'Просмотр', 'resource_type_id' => $type->id]);
        $update = Action::create(['name' => 'update', 'title' => 'Изменение', 'resource_type_id' => $type->id]);

        $order1 = Resource::create([
            'title' => 'Заказ #1',
            'resource_type_id' => $type->id,
            'origin_kind' => 'project',
            'origin_module' => 'orders',
            'object_type' => 'order',
            'object_key' => '1',
        ]);
        $order2 = Resource::create([
            'title' => 'Заказ #2',
            'resource_type_id' => $type->id,
            'origin_kind' => 'project',
            'origin_module' => 'orders',
            'object_type' => 'order',
            'object_key' => '2',
        ]);

        $role = Role::create(['title' => 'Менеджер']);
        RolePermission::create([
            'role_id' => $role->id,
            'resource_type_id' => $type->id,
            'resource_id' => null,
            'action_id' => $read->id,
        ]);
        RolePermission::create([
            'role_id' => $role->id,
            'resource_type_id' => $type->id,
            'resource_id' => $order1->id,
            'action_id' => $update->id,
        ]);

        $manager = User::factory()->create(['login' => 'manager']);
        $manager->roles()->attach($role);

        $this->assertTrue($manager->hasPermission('orders', 'read'));
        $this->assertTrue($manager->hasPermission('orders', 'read', $order2));
        $this->assertFalse($manager->hasPermission('orders', 'update'));
        $this->assertTrue($manager->hasPermission('orders', 'update', $order1));
        $this->assertFalse($manager->hasPermission('orders', 'update', $order2));

        $admin = User::factory()->create(['login' => 'admin']);
        $this->assertTrue($admin->hasPermission('orders', 'delete'));
    }

    public function test_roles_are_many_to_many(): void
    {
        $user = User::factory()->create();
        $role1 = Role::create(['title' => 'Роль 1']);
        $role2 = Role::create(['title' => 'Роль 2']);
        $user->roles()->attach([$role1->id, $role2->id]);

        $this->assertCount(2, $user->fresh()->roles);
    }
}
