<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\User;
use App\Services\OfferParser;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_protocol_changes_are_visible_on_existing_models_and_new_protocols_are_selectable(): void
    {
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $category = CatalogCategory::create(['title' => 'Датчики']);
        $category->models()->create(['title' => 'Датчик', 'protocol' => 'zigbee']);
        $url = '/pro/directories/protocols';

        $this->put($url.'/zigbee', ['code' => 'other', 'title' => 'Zigbee 3', 'logo' => 'zigbee.svg'])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->post($url, ['code' => 'thread', 'title' => 'Thread'])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSeeText('Справочники')->assertSee('value="Thread"', false);
        $this->get('/pro/catalog/models', ['X-Pro-Panel' => '1'])->assertSee('alt="Zigbee 3"', false);
        $this->get('/pro/catalog/models/create', ['X-Pro-Panel' => '1'])->assertSee('value="thread"', false);
        $this->assertDatabaseHas('device_models', ['title' => 'Датчик', 'protocol' => 'zigbee']);
        $this->assertDatabaseMissing('device_protocols', ['code' => 'other']);
    }

    public function test_marketplace_domains_are_unique_and_classify_links_in_catalog(): void
    {
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $url = '/pro/directories/marketplaces';
        $this->get($url)->assertOk()->assertSee('www.ozon.ru');

        $this->post($url, ['code' => 'shop', 'title' => 'Новый магазин', 'domains' => "Shop.Example\nshop.example"])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('value="Новый магазин"', false);
        $this->put($url.'/shop', ['title' => 'Конфликт', 'domains' => 'ozon.ru'])
            ->assertSessionHasErrors('domains.0');
        $this->assertDatabaseHas('marketplaces', ['code' => 'shop', 'title' => 'Новый магазин']);

        $model = CatalogCategory::create(['title' => 'Лампы'])->models()->create(['title' => 'Лампа']);
        $offer = $model->offers()->create(['url' => 'https://shop.example/123']);
        $this->assertSame('shop', $offer->marketplace());
        Http::fake();
        $this->assertSame('shop', app(OfferParser::class)->preview($offer->url)['shop']);
        Http::assertNothingSent();
    }

    public function test_directory_panels_and_mutations_require_permissions(): void
    {
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::factory()->create());

        $this->get('/pro')->assertDontSee('data-nav-group="directories"', false);
        $this->get('/pro/directories/protocols')->assertForbidden();
        $this->put('/pro/directories/marketplaces/wb', ['title' => 'Изменение'])->assertForbidden();
        $this->get('/pro/directories/hardware-versions')->assertForbidden();
        $this->post('/pro/directories/firmware-versions', ['title' => '1.0.0'])->assertForbidden();
    }
}
