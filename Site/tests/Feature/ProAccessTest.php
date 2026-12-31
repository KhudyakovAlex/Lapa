<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
    }

    public function test_guest_is_redirected_to_login_and_nobody_indexes(): void
    {
        $this->get('/pro')->assertRedirect('/pro/login');
        $this->get('/pro/login')->assertOk()->assertSee('noindex, nofollow', false);
        $this->get('/pro/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_workspace_batches_permissions_and_reloads_them_after_revocation(): void
    {
        $user = User::factory()->create(['login' => 'operator', 'status' => 'active']);
        $user->roles()->attach(Role::where('is_system', true)->sole());
        $this->actingAs($user);
        DB::enableQueryLog();
        $this->get('/pro')->assertOk()->assertSee('data-key="models"', false);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        foreach (['role_permissions', 'resources'] as $table) {
            $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, $table)));
        }

        $user->roles()->detach();
        $this->get('/pro')->assertOk()->assertDontSee('data-key="models"', false);
        $this->get('/pro/catalog/models')->assertForbidden();
    }

    public function test_admin_can_login_and_manage_users_and_roles(): void
    {
        $this->post('/pro/login', ['login' => 'admin', 'password' => 'admin12345'])
            ->assertRedirect('/pro');

        $this->get('/pro')->assertOk()
            ->assertSee('id="workspace"', false)
            ->assertSee('href="'.url('/').'" target="_self">На сайт</a>', false)
            ->assertSee('data-key="users"', false)
            ->assertSee('data-key="roles"', false)
            ->assertSee('data-key="models"', false);
        $this->get('/pro/roles', ['X-Pro-Panel' => '1'])->assertOk()
            ->assertDontSee('id="workspace"', false)
            ->assertSee('data-route="pro.roles.index"', false);

        $this->post('/pro/users', ['login' => 'Manager', 'password' => 'secret1', 'roles' => []])
            ->assertRedirect('/pro/users');
        $user = User::where('login', 'manager')->firstOrFail();
        $this->assertSame('active', $user->status);

        $roleId = Role::where('is_system', true)->value('id');
        $this->post('/pro/users', ['login' => 'worker', 'password' => 'secret1', 'roles' => [$roleId]])
            ->assertRedirect('/pro/users');
        $this->assertTrue(User::where('login', 'worker')->first()->roles()->whereKey($roleId)->exists());

        $this->put('/pro/users/'.$user->id, ['login' => 'manager', 'status' => 'blocked', 'password' => ''])
            ->assertRedirect('/pro/users');
        $this->assertSame('blocked', $user->fresh()->status);

        $this->post('/pro/roles', ['title' => 'Менеджер'])->assertRedirect();
        $role = Role::where('title', 'Менеджер')->firstOrFail();
        $actionId = Action::whereHas('type', fn ($q) => $q->where('name', 'users'))
            ->where('name', 'read')->value('id');
        $usersPanelId = \App\Models\Resource::where('object_key', 'users')->value('id');
        $this->put('/pro/roles/'.$role->id, [
            'title' => 'Менеджер',
            'permissions' => [$actionId],
            'panels' => [$usersPanelId],
        ])->assertRedirect();

        $this->get(route('pro.roles.edit', $role))->assertOk()->assertSeeInOrder([
            'class="permission-matrix"',
            'aria-label="Пользователи — открыть панель" checked',
            'aria-label="Пользователи — Просмотр" checked',
            'aria-label="Пользователи — Изменение"',
            '</table>',
        ], false);

        $manager = User::factory()->create(['login' => 'manager2']);
        $manager->roles()->attach($role->id);
        $this->actingAs($manager)->get('/pro/users')->assertOk()
            ->assertSee('data-key="users"', false)
            ->assertDontSee('data-key="roles"', false)
            ->assertDontSee('data-key="tree"', false);
        $this->get('/pro/roles', ['X-Pro-Panel' => '1'])->assertForbidden();
        $this->actingAs($manager)->get('/pro/users/create')->assertForbidden();
        $this->actingAs($manager)->get('/pro/roles/create')->assertForbidden();
        $this->actingAs($manager)->get('/pro/catalog')->assertForbidden();
    }

    public function test_blocked_user_cannot_login_and_admin_is_protected(): void
    {
        User::factory()->create(['login' => 'blocked', 'password' => 'secret1', 'status' => 'blocked']);
        $this->post('/pro/login', ['login' => 'blocked', 'password' => 'secret1'])->assertSessionHasErrors('login');

        $admin = User::where('login', 'admin')->firstOrFail();
        $this->actingAs($admin)->delete('/pro/users/'.$admin->id)->assertForbidden();
        $systemRole = Role::where('is_system', true)->firstOrFail();
        $this->actingAs($admin)->delete('/pro/roles/'.$systemRole->id)->assertForbidden();
    }
}
