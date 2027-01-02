<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutVite();
    }

    public function test_admin_can_close_and_reopen_all_client_pages_without_locking_pro(): void
    {
        $admin = User::factory()->create(['login' => 'admin']);
        $this->actingAs($admin)->get('/pro')->assertOk()->assertSee('Сайт в разработке')
            ->assertSee('aria-checked="false"', false);
        $this->putJson('/pro/client-maintenance', ['enabled' => true])->assertOk()->assertJsonPath('enabled', true);
        $this->post('/pro/logout');
        $this->get('/pro/login')->assertOk();

        $urls = ['/', '/komplekt/1', '/komplekt/2', '/komplekt/3', '/komplekt/house'];
        foreach ($urls as $url) {
            $page = $this->get($url)->assertStatus(503)->assertHeader('Retry-After', '3600')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('Сайт находится в разработке')->assertDontSee('Путь к вашему умному дому');
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
        }

        $this->actingAs($admin);
        foreach (['/pro', '/pro/app'] as $url) {
            $this->get($url)->assertOk()->assertSee('Сайт в разработке')->assertSee('aria-checked="true"', false);
        }
        $this->putJson('/pro/client-maintenance', ['enabled' => false])->assertOk()->assertJsonPath('enabled', false);
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertSee('Путь к вашему умному дому');
        }
    }

    public function test_only_admin_can_change_the_mode_and_must_supply_a_boolean(): void
    {
        $url = '/pro/client-maintenance';
        $this->putJson($url, ['enabled' => true])->assertRedirect('/pro/login');
        $this->actingAs(User::factory()->create(['login' => 'worker']));
        $this->get('/pro')->assertOk()->assertDontSee('client-maintenance');
        $this->get('/pro/app')->assertOk()->assertDontSee('client-maintenance');
        $this->putJson($url, ['enabled' => true])->assertForbidden();

        $this->actingAs(User::factory()->create(['login' => 'admin']));
        $this->putJson($url, [])->assertUnprocessable();
        $this->putJson($url, ['enabled' => 'maybe'])->assertUnprocessable();
        $this->get('/')->assertOk();
    }
}
