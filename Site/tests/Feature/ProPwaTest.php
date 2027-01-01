<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProPwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_files_are_public_and_scoped_to_pro(): void
    {
        $this->get('/pro/login')->assertOk()->assertSee('rel="manifest"', false)
            ->assertSee('/pro/app.webmanifest')->assertSee('/build/pro/icon-180.png');
        $file = $this->get('/pro/app.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')->assertHeaderMissing('Set-Cookie');
        $manifest = json_decode($file->getFile()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('/pro/app', $manifest['start_url']);
        $this->assertSame('/pro/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->get('/pro/sw.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_launch_and_sign_in_open_the_mobile_workspace(): void
    {
        $this->seed(AccessSeeder::class);
        $this->get('/pro/app')->assertRedirect('/pro/login');
        $credentials = ['login' => 'admin', 'password' => 'admin12345'];
        $this->post('/pro/login', $credentials)->assertRedirect('/pro/app');
        $this->get('/pro/app')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('id="workspace"', false)->assertDontSee('id="initial-layouts"', false)
            ->assertDontSee('Обзор')->assertDontSee('Рабочее пространство')->assertDontSee('Для телефона')
            ->assertDontSee('На сайт')->assertDontSee('Раскладки')->assertSee('href="#profile"', false)
            ->assertSeeInOrder(['href="#/pro/map"', 'popovertarget="panels-catalog"', 'popovertarget="panels-inventory"',
                'popovertarget="panels-directories"', 'popovertarget="panels-access"'], false)
            ->assertSee('id="panels-inventory" popover', false)->assertSee('href="#/pro/orders"', false)
            ->assertSee('href="#/pro/instances"', false)->assertSee('href="#scan"', false)
            ->assertSee('href="#/pro/marketplaces"', false)->assertSee('href="#/pro/catalog/models"', false);
        $this->get('/pro')->assertOk()->assertSee('id="workspace"', false)->assertDontSee('class="tabs"', false);
        $mobile = ['X-Pro-Panel' => 'mobile'];
        $this->get('/pro/instances', $mobile)->assertOk()->assertSee('class="filters"', false)->assertDontSee('<table', false);
        $this->get('/pro/catalog/models', $mobile)->assertOk()->assertSee('Поиск модели')->assertDontSee('model-save');
        $this->get('/pro/marketplaces', $mobile)->assertOk()->assertSee('Мои закупки')->assertDontSee('data-sync');
        $this->get('/pro/marketplaces?accounts=1', $mobile)->assertOk()->assertSee('data-marketplaces');
        foreach (['/pro/map', '/pro/users', '/pro/warehouses/create', '/pro/orders'] as $path) {
            $this->get($path, $mobile)->assertOk()->assertSee('<main data-route=', false)
                ->assertDontSee('id="workspace"', false)->assertDontSee('class="tabs"', false);
        }
        $this->post('/pro/logout')->assertRedirect('/pro/login');
        $this->post('/pro/login', $credentials + ['standalone' => '1'])->assertRedirect('/pro/app');
    }

    public function test_pwa_respects_permissions_and_fragments_omit_the_shell(): void
    {
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::factory()->create(['login' => 'visitor', 'status' => 'active']));
        $this->get('/pro/app')->assertOk()->assertDontSee('/pro/catalog/models')->assertDontSee('href="#scan"', false)
            ->assertDontSee('popovertarget="panels-inventory"', false)->assertDontSee('popovertarget="panels-access"', false)
            ->assertDontSee('/pro/instances')->assertDontSee('/pro/marketplaces')->assertDontSee('/pro/users');
        foreach (['/pro/catalog/models', '/pro/instances', '/pro/marketplaces'] as $path) {
            $this->get($path, ['X-Pro-Panel' => 'mobile'])->assertForbidden();
        }
        $this->get('/pro/app', ['X-Pro-Panel' => '1'])->assertOk()
            ->assertDontSee('app.webmanifest')->assertDontSee('sw.js')->assertDontSee('id="workspace"', false);
    }

    public function test_expired_mobile_request_returns_to_the_mobile_entry_after_login(): void
    {
        $this->seed(AccessSeeder::class);
        $this->get('/pro/instances', ['X-Pro-Panel' => 'mobile'])->assertRedirect('/pro/login');
        $this->post('/pro/login', ['login' => 'admin', 'password' => 'admin12345'])->assertRedirect('/pro/app');
    }
}
