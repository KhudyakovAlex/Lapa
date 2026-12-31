<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProWorkspaceLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_named_layouts_are_private_and_can_be_replaced(): void
    {
        $alice = User::factory()->create(['login' => 'alice']);
        $bob = User::factory()->create(['login' => 'bob']);
        $original = $this->state(640);
        $updated = $this->state(800);

        $id = $this->actingAs($alice)->postJson('/pro/layouts', ['name' => 'Рабочая', 'state' => $original])
            ->assertCreated()->json('id');
        $this->postJson('/pro/layouts', ['name' => 'Рабочая', 'state' => $original])->assertOk()->assertJsonPath('id', $id);
        $this->postJson('/pro/layouts', ['name' => 'Рабочая', 'state' => $updated])->assertConflict();
        $this->getJson('/pro/layouts')->assertJsonPath('personal.0.state.layout.grid.width', 640);
        $this->putJson('/pro/layouts/'.$id, ['state' => $updated])->assertOk();

        $this->actingAs($bob)->getJson('/pro/layouts')->assertJsonCount(0, 'personal');
        $this->putJson('/pro/layouts/'.$id, ['state' => $original])->assertNotFound();
        $this->deleteJson('/pro/layouts/'.$id)->assertNotFound();
        $this->postJson('/pro/layouts', ['name' => 'Рабочая', 'state' => $original])->assertCreated();

        $this->actingAs($alice)->getJson('/pro/layouts')->assertJsonPath('personal.0.state.layout.grid.width', 800);
        $this->deleteJson('/pro/layouts/'.$id)->assertNoContent();
        $this->getJson('/pro/layouts')->assertJsonCount(0, 'personal');
        $this->actingAs($bob)->getJson('/pro/layouts')->assertJsonPath('personal.0.state.layout.grid.width', 640);
    }

    public function test_only_admin_can_replace_a_fixed_default_layout(): void
    {
        $admin = User::factory()->create(['login' => 'admin']);
        $worker = User::factory()->create(['login' => 'worker']);
        $payload = ['state' => $this->state(640)];

        $this->getJson('/pro/layouts')->assertRedirect('/pro/login');
        $this->actingAs($worker)->putJson('/pro/layouts/defaults/catalog', $payload)->assertForbidden();
        $this->getJson('/pro/layouts')->assertJsonPath('defaults.catalog', null);

        $this->actingAs($admin)->putJson('/pro/layouts/defaults/catalog', $payload)->assertNoContent();
        $this->putJson('/pro/layouts/defaults/custom', $payload)->assertNotFound();
        $this->postJson('/pro/layouts/defaults', $payload)->assertNotFound();
        $this->deleteJson('/pro/layouts/defaults/catalog')->assertMethodNotAllowed();

        $this->actingAs($worker)->getJson('/pro/layouts')->assertJsonCount(3, 'defaults')
            ->assertJsonPath('defaults.catalog.layout.grid.width', 640);
    }

    public function test_layout_links_must_be_local_pro_panels(): void
    {
        $user = User::factory()->create();
        $state = $this->state(640);
        $state['urls']['tree'] = 'https://example.test/pro/catalog';

        $this->actingAs($user)->postJson('/pro/layouts', ['name' => 'Рабочая', 'state' => $state])
            ->assertUnprocessable()->assertJsonValidationErrors('state.urls.tree');
        $this->getJson('/pro/layouts')->assertJsonCount(0, 'personal');
    }

    public function test_map_is_a_pro_panel_and_can_be_saved_in_a_layout(): void
    {
        $this->get('/pro/map')->assertRedirect('/pro/login');

        $this->actingAs(User::factory()->create());
        $this->get('/pro')->assertOk()->assertSee('data-key="map"', false);
        $this->get('/pro/map', ['X-Pro-Panel' => '1'])->assertOk()
            ->assertSee('data-route="pro.map"', false)->assertSee('data-pro-map', false);

        $state = $this->state(640);
        $group = &$state['layout']['grid']['root']['data'][0]['data'];
        $group['views'] = ['map'];
        $group['activeView'] = 'map';
        $state['layout']['panels'] = ['map' => ['id' => 'map', 'contentComponent' => 'map', 'title' => 'Карта']];
        $state['urls'] = ['map' => '/pro/map'];

        $this->postJson('/pro/layouts', ['name' => 'Карта', 'state' => $state])
            ->assertCreated()->assertJsonPath('state.urls.map', '/pro/map');
    }

    private function state(int $width): array
    {
        return [
            'layout' => [
                'grid' => [
                    'root' => ['type' => 'branch', 'data' => [
                        ['type' => 'leaf', 'data' => ['id' => '1', 'views' => ['tree'], 'activeView' => 'tree'], 'size' => $width],
                    ]],
                    'width' => $width,
                    'height' => 480,
                    'orientation' => 'HORIZONTAL',
                ],
                'panels' => ['tree' => ['id' => 'tree', 'contentComponent' => 'tree', 'title' => 'Категории']],
                'activeGroup' => '1',
            ],
            'urls' => ['tree' => '/pro/catalog'],
        ];
    }
}
