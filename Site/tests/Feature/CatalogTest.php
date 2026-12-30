<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use App\Models\DevicePhoto;
use App\Models\Resource;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
    }

    public function test_filter_reads_categories_once_regardless_of_depth(): void
    {
        $root = $node = CatalogCategory::create(['title' => 'Корень']);
        foreach (range(1, 10) as $level) {
            $node = $node->children()->create(['title' => "Уровень $level"]);
        }

        $node->models()->create(['title' => 'Датчик', 'protocol' => 'zigbee']);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        DB::enableQueryLog();
        $this->get("/pro/catalog/models?category={$root->id}", ['X-Pro-Panel' => '1'])->assertOk()->assertSee('Датчик');
        $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'catalog_categories'));
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
    }

    public function test_model_panel_returns_card_and_offers_without_list(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $lamp = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $lamp->offers()->create(['url' => 'https://example.org/lamp']);
        $category->models()->create(['title' => 'Бра', 'protocol' => 'zigbee']);
        $url = "/pro/catalog/models?category={$category->id}&model={$lamp->id}";
        $headers = ['X-Pro-Panel' => 'model'];

        $this->get($url, $headers)->assertRedirect('/pro/login');
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $this->get($url, $headers)->assertOk()
            ->assertSee('id="model-save"', false)->assertSee('data-open-offers')
            ->assertSee('https://example.org/lamp')->assertDontSee('models-layout')->assertDontSee('Бра');
        $this->get('/pro/catalog/models?model=99999', $headers)->assertNotFound();
        $this->get($url, ['X-Pro-Panel' => '1'])->assertOk()->assertSee('models-layout')->assertSee('Бра');
    }

    public function test_model_list_preloads_only_first_eight_cards_with_their_own_offers(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        foreach (range(1, 9) as $number) {
            $model = $category->models()->create(['title' => "Лампа $number", 'protocol' => 'zigbee']);
            $model->offers()->create(['url' => "https://example.org/$number"]);
        }
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $response = $this->get('/pro/catalog/models', ['X-Pro-Panel' => '1'])->assertOk();
        $this->assertSame(8, substr_count($response->getContent(), '<template data-card='));
        $response->assertSeeInOrder(['Модель «Лампа 1»', 'https://example.org/1', 'Модель «Лампа 2»', 'https://example.org/2'])
            ->assertDontSee('Модель «Лампа 9»')->assertSee('Лампа 9');
    }

    public function test_guest_cannot_open_catalog(): void
    {
        $this->get('/pro/catalog')->assertRedirect('/pro/login');
    }

    public function test_offer_preview_uses_product_data_and_does_not_save(): void
    {
        Http::preventStrayRequests();
        Http::fake(['www.ozon.ru/*' => Http::response(<<<'HTML'
            <script type="application/ld+json">
            {"@type":"Product","offers":{"priceCurrency":"RUB","price":"1458.50"}}
            </script>
            <div data-widget="webDelivery">Доставка через 2–3 дня</div>
            HTML)]);
        $this->actingAs(User::where('login', 'admin')->firstOrFail())
            ->postJson('/pro/catalog/offers/preview', ['url' => 'https://www.ozon.ru/product/switch-123/'])
            ->assertOk()->assertJson([
                'shop' => 'ozon', 'price' => '1458.50', 'delivery_from' => 2, 'delivery_to' => 3,
            ]);
        $this->assertDatabaseCount('device_offers', 0);
    }

    public function test_offer_preview_limits_redirects_and_accepts_pasted_text(): void
    {
        Http::preventStrayRequests();
        Http::fake(['www.wildberries.ru/*' => Http::response('', 302, ['Location' => 'https://example.com/'])]);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $url = 'https://www.wildberries.ru/catalog/123/detail.aspx';
        $this->postJson('/pro/catalog/offers/preview', compact('url'))->assertOk()
            ->assertJson(['shop' => 'wb'])->assertJsonMissingPath('price');
        $this->postJson('/pro/catalog/offers/preview', ['url' => $url, 'text' => '1 458,90 ₽ Доставка завтра'])
            ->assertOk()->assertJson(['price' => '1458.90', 'delivery_from' => 1, 'delivery_to' => 1]);
        $this->postJson('/pro/catalog/offers/preview', ['url' => $url, 'text' => '1 458 ₽ или 1 800 ₽'])
            ->assertOk()->assertJsonMissingPath('price');
        Http::assertSentCount(1);
    }

    public function test_dev_ozon_import_validates_input_and_deduplicates_by_article_per_model(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();
        $category = CatalogCategory::create(['title' => 'Без нуля']);
        $model = DeviceModel::create(['title' => 'двухклавишный', 'category_id' => $category->id, 'protocol' => 'zigbee']);
        $catalog = $this->actingAs($admin)->getJson('/pro/catalog/dev/ozon')->assertOk()
            ->assertJsonPath('models.0.id', $model->id)->assertJsonPath('models.0.protocol', 'Zigbee');
        $path = '/pro/catalog/dev/ozon/'.$model->id;
        $offer = ['model' => $catalog->json('models.0'), 'url' => 'https://www.ozon.ru/product/switch-6741692370/', 'price' => '778',
            'delivery_from' => 0, 'delivery_to' => 2];
        $this->postJson($path, ['model' => ['id' => 999]] + $offer)->assertConflict();
        $this->postJson($path, ['url' => 'https://example.com/product/1'] + $offer)->assertUnprocessable();
        $this->postJson($path, ['delivery_from' => 5] + $offer)->assertUnprocessable();
        $this->postJson($path, $offer)->assertOk()->assertJsonPath('created', true)
            ->assertJsonStructure(['panel', 'id']);
        $this->postJson($path, ['url' => 'https://ozon.ru/product/6741692370/', 'price' => '819'] + $offer)
            ->assertOk()->assertJsonPath('created', false);
        $this->assertDatabaseCount('device_offers', 1);
        $this->assertDatabaseHas('device_offers', ['shop' => 'ozon', 'price' => 778, 'delivery_from' => 0]);
        $other = $model->replicate();
        $other->title = 'Другая модель';
        $other->save();
        $offer['model']['id'] = $other->id;
        $offer['model']['title'] = $other->title;
        $this->postJson('/pro/catalog/dev/ozon/'.$other->id, $offer)->assertJsonPath('created', true);
    }

    public function test_agent_appends_once_and_panel_receives_collapsed_row(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = DeviceModel::create(['title' => 'Лампа', 'category_id' => $category->id, 'protocol' => 'zigbee']);
        $first = $model->offers()->create(['url' => 'https://example.org/1', 'sort_order' => 3]);
        $panel = "/pro/catalog/models/{$model->id}/offers?after={$first->id}";
        $this->actingAs($admin)->get($panel)->assertNoContent();
        $this->artisan('offer:reject', ['user' => $admin->id, 'model' => $model->id,
            'check' => 'current', 'reason' => 'Wi-Fi вместо Zigbee'])->assertSuccessful();
        $this->get($panel.'&check=previous')->assertNoContent();
        $this->get($panel.'&check=current')->assertExactJson(['reason' => 'Wi-Fi вместо Zigbee']);
        $this->assertDatabaseCount('device_offers', 1);
        $args = ['user' => $admin->id, 'model' => $model->id, 'url' => 'https://ozon.ru/product/2/',
            '--shop' => 'ozon', '--price' => '1458.50', '--from' => '0', '--to' => '1'];
        $this->artisan('offer:add', ['--to' => '-1'] + $args)->assertFailed();
        $this->artisan('offer:add', $args)->assertSuccessful();
        $this->artisan('offer:add', $args)->assertSuccessful();
        $this->assertCount(2, $model->offers);
        $last = $model->offers->last();
        $this->assertSame(4, $last->sort_order);
        $this->assertSame('1458.50', $last->price);
        $this->get($panel)->assertOk()->assertSeeInOrder(['example.org', '1 458,50 ₽'])
            ->assertDontSee('Wi-Fi вместо Zigbee')
            ->assertDontSee('title="Скопируйте ссылку на товар, чтобы создать промпт для агента."', false)
            ->assertDontSee('Разрешить доступ к буферу')
            ->assertDontSee('data-offer-id="'.$last->id.'" open', false);
    }

    public function test_admin_manages_tree_models_and_offers(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();

        $this->actingAs($admin)->get('/pro/catalog')->assertOk()->assertSee('Каталог пуст');

        $this->actingAs($admin)->post('/pro/catalog/categories', ['title' => 'Освещение'])
            ->assertRedirect('/pro/catalog');
        $root = CatalogCategory::where('title', 'Освещение')->firstOrFail();

        $this->actingAs($admin)->post('/pro/catalog/categories', ['title' => 'Лампы', 'parent_id' => $root->id])
            ->assertRedirect('/pro/catalog');
        $child = CatalogCategory::where('title', 'Лампы')->firstOrFail();

        $this->actingAs($admin)->post('/pro/catalog/models', [
            'title' => 'Aqara T1',
            'category_id' => $child->id,
            'protocol' => 'zigbee',
            'description' => 'Выключатель двухклавишный',
        ])->assertRedirect();
        $model = DeviceModel::where('title', 'Aqara T1')->firstOrFail();
        $this->assertSame('zigbee', $model->protocol);
        $this->assertSame('Выключатель двухклавишный', $model->description);

        $this->actingAs($admin)->post('/pro/catalog/models', [
            'title' => 'Без протокола',
            'category_id' => $child->id,
            'protocol' => 'bad',
        ])->assertSessionHasErrors('protocol');

        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'shop' => 'ozon',
            'url' => 'https://ozon.ru/product/1',
            'price' => '1 990,50',
            'delivery_from' => '2',
            'delivery_to' => '5',
        ])->assertRedirect();
        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'url' => 'https://wildberries.ru/catalog/2',
        ])->assertRedirect();
        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'shop' => 'amazon',
            'url' => 'https://example.com/3',
        ])->assertSessionHasErrors('shop');

        $this->assertCount(2, $model->offers);
        $ozon = DeviceOffer::where('shop', 'ozon')->firstOrFail();
        $this->assertSame('1990.50', $ozon->price);
        $this->assertSame(2, $ozon->delivery_from);
        $this->assertSame(5, $ozon->delivery_to);
        $this->assertSame('с 2 по 5 дн.', $ozon->deliveryLabel());

        $this->actingAs($admin)->get('/pro/catalog')
            ->assertOk()
            ->assertSeeInOrder(['Дерево категорий', 'Освещение', 'Лампы'])
            ->assertDontSee('Aqara T1')
            ->assertDontSee('+ модель')
            ->assertDontSee('Удалить категорию?');

        $this->actingAs($admin)->get('/pro/catalog/models?category='.$child->id.'&model='.$model->id)
            ->assertOk()
            ->assertSee('+ Предложение')
            ->assertDontSee('Через агента')
            ->assertSee('data-offers data-model-id="'.$model->id.'"', false)
            ->assertSee('model='.$model->id.'#offers', false)
            ->assertSeeInOrder(['Лампы', 'Aqara T1', 'Zigbee', 'Озон', '1 990,50 ₽', 'с 2 по 5 дн.', 'wildberries.ru']);

        $offer = DeviceOffer::where('shop', 'ozon')->firstOrFail();
        $this->actingAs($admin)->put("/pro/catalog/offers/{$offer->id}", [
            'shop' => 'wb',
            'url' => 'https://wildberries.ru/catalog/1',
            'price' => '1500',
            'delivery_from' => '3',
        ])->assertRedirect();
        $this->assertSame('wb', $offer->fresh()->shop);
        $this->assertSame('1500.00', $offer->fresh()->price);
        $this->assertSame(3, $offer->fresh()->delivery_from);
        $this->assertNull($offer->fresh()->delivery_to);
        $this->assertSame('от 3 дн.', $offer->fresh()->deliveryLabel());
        $offer->update(['delivery_from' => null, 'delivery_to' => 7]);
        $this->assertSame('до 7 дн.', $offer->fresh()->deliveryLabel());
        $offer->update(['delivery_from' => 3, 'delivery_to' => 3]);
        $this->assertSame('3 дня', $offer->fresh()->deliveryLabel());
        $offer->update(['delivery_from' => 1, 'delivery_to' => 1]);
        $this->assertSame('1 день', $offer->fresh()->deliveryLabel());
        $offer->update(['delivery_from' => 5, 'delivery_to' => 5]);
        $this->assertSame('5 дней', $offer->fresh()->deliveryLabel());
        $this->assertSame('ВБ', $offer->fresh()->label());

        // Несколько фото за раз, удаление одного и очистка файлов.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $makePng = function () use ($png) {
            $path = tempnam(sys_get_temp_dir(), 'lapa');
            file_put_contents($path, $png);

            return new UploadedFile($path, 'photo.png', 'image/png', null, true);
        };

        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}", [
            '_method' => 'put',
            'title' => 'Aqara T1',
            'category_id' => $child->id,
            'protocol' => 'matter_wifi',
            'photos' => [$makePng(), $makePng()],
        ])->assertRedirect(route('pro.catalog.models.index', ['category' => $child->id, 'model' => $model->id]))
            ->assertSessionHasNoErrors();
        $model->refresh();
        $this->assertSame('matter_wifi', $model->protocol);
        $this->assertCount(2, $model->photos);

        $photoPaths = $model->photos->pluck('path')->all();
        foreach ($photoPaths as $photoPath) {
            $this->assertFileExists(public_path($photoPath));
        }
        $this->actingAs($admin)->get('/pro/catalog/models?category='.$child->id)->assertOk()->assertSee($photoPaths[0]);

        $photo = $model->photos->first();
        $this->actingAs($admin)->delete("/pro/catalog/photos/{$photo->id}")->assertRedirect();
        $this->assertSame(1, $model->photos()->count());
        $this->assertFileDoesNotExist(public_path($photoPaths[0]));

        $this->actingAs($admin)->get('/pro/catalog/categories/create')->assertOk();
        $this->actingAs($admin)->get("/pro/catalog/categories/{$child->id}/edit")->assertOk();
        $this->actingAs($admin)->get('/pro/catalog/models/create')->assertOk();
        $this->actingAs($admin)->get("/pro/catalog/models/{$model->id}/edit")
            ->assertRedirect(route('pro.catalog.models.index', ['category' => $child->id, 'model' => $model->id]));

        $this->actingAs($admin)->delete("/pro/catalog/offers/{$offer->id}")->assertRedirect();
        $this->assertSame(1, $model->offers()->count());

        // Непустые категории удалять нельзя.
        $this->actingAs($admin)->delete("/pro/catalog/categories/{$child->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($child->fresh());

        $this->actingAs($admin)->delete("/pro/catalog/models/{$model->id}")
            ->assertRedirect(route('pro.catalog.models.index', ['category' => $child->id]));
        $this->assertDatabaseCount('device_models', 0);
        $this->assertDatabaseCount('device_offers', 0);
        $this->assertDatabaseCount('device_photos', 0);
        $this->assertFileDoesNotExist(public_path($photoPaths[1]));

        $this->actingAs($admin)->delete("/pro/catalog/categories/{$child->id}")->assertRedirect('/pro/catalog');
        $this->actingAs($admin)->delete("/pro/catalog/categories/{$root->id}")->assertRedirect('/pro/catalog');
        $this->assertDatabaseCount('catalog_categories', 0);
    }

    public function test_offer_requires_http_url_and_category_cannot_loop(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();
        $parent = CatalogCategory::create(['title' => 'Хабы']);
        $child = CatalogCategory::create(['title' => 'Шлюзы', 'parent_id' => $parent->id]);
        $model = DeviceModel::create(['title' => 'Lapa Hub', 'category_id' => $parent->id]);

        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('url');
        $this->assertDatabaseCount('device_offers', 0);

        // Русские форматы цены принимаются, ошибка — по-русски.
        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'url' => 'https://ozon.ru/product/9',
            'price' => '1 222',
        ])->assertRedirect();
        $this->assertSame('1222.00', DeviceOffer::latest('id')->firstOrFail()->price);
        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'url' => 'https://ozon.ru/product/10',
            'price' => 'abc',
        ])->assertSessionHasErrors(['price' => 'Поле «цена» должно быть числом.']);

        // Вторая граница срока не может быть меньше первой.
        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", [
            'url' => 'https://ozon.ru/product/11',
            'delivery_from' => '5',
            'delivery_to' => '2',
        ])->assertSessionHasErrors('delivery_to');

        $this->actingAs($admin)->put("/pro/catalog/categories/{$parent->id}", [
            'title' => 'Хабы',
            'parent_id' => $child->id,
        ])->assertSessionHasErrors('parent_id');
        $this->assertNull($parent->fresh()->parent_id);
    }

    public function test_categories_and_models_move_up_and_down_among_siblings(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();

        $c1 = CatalogCategory::create(['title' => 'Категория А', 'sort_order' => 1]);
        $c2 = CatalogCategory::create(['title' => 'Категория Б', 'sort_order' => 2]);
        $c3 = CatalogCategory::create(['title' => 'Категория В', 'sort_order' => 3]);
        $other = CatalogCategory::create(['title' => 'Категория Г', 'parent_id' => $c2->id, 'sort_order' => 1]);

        $this->actingAs($admin)->post("/pro/catalog/categories/{$c3->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->actingAs($admin)->get('/pro/catalog')
            ->assertOk()
            ->assertSeeInOrder(['Категория А', 'Категория В', 'Категория Б'], false);

        // Верхний пункт выше не уходит, чужая ветка не перемешивается.
        $this->actingAs($admin)->post("/pro/catalog/categories/{$c1->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame(1, $c1->fresh()->sort_order);
        $this->assertSame(1, $other->fresh()->sort_order);

        $this->actingAs($admin)->post("/pro/catalog/categories/{$c3->id}/move", ['direction' => 'down'])->assertRedirect();
        $this->assertSame(3, $c3->fresh()->sort_order);

        $m1 = DeviceModel::create(['title' => 'Модель А', 'category_id' => $c1->id, 'sort_order' => 1]);
        $m2 = DeviceModel::create(['title' => 'Модель Б', 'category_id' => $c1->id, 'sort_order' => 2]);
        $childModel = DeviceModel::create(['title' => 'Модель В', 'category_id' => $other->id, 'sort_order' => 1]);

        $m3 = DeviceModel::create(['title' => 'Модель Г', 'category_id' => $c1->id, 'sort_order' => 3]);
        $this->actingAs($admin)->post("/pro/catalog/models/{$m2->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->actingAs($admin)->get('/pro/catalog/models?category='.$c1->id)
            ->assertOk()
            ->assertSeeInOrder(['Категория А', 'Модель Б', 'Модель А', 'Модель Г'], false);

        $this->actingAs($admin)->post("/pro/catalog/models/{$m1->id}/move", ['direction' => 'down'])->assertRedirect();
        $this->assertSame(3, $m1->fresh()->sort_order);
        $this->assertSame(1, $childModel->fresh()->sort_order);
    }

    public function test_photos_and_offers_can_be_reordered_and_main_photo_chosen(): void
    {
        $admin = User::where('login', 'admin')->firstOrFail();
        $category = CatalogCategory::create(['title' => 'Категория']);
        $model = DeviceModel::create(['title' => 'Модель', 'category_id' => $category->id]);

        $p1 = DevicePhoto::create(['device_model_id' => $model->id, 'path' => 'uploads/catalog/x1.jpg', 'sort_order' => 1]);
        $p2 = DevicePhoto::create(['device_model_id' => $model->id, 'path' => 'uploads/catalog/x2.jpg', 'sort_order' => 2]);
        $p3 = DevicePhoto::create(['device_model_id' => $model->id, 'path' => 'uploads/catalog/x3.jpg', 'sort_order' => 3]);

        $this->actingAs($admin)->post("/pro/catalog/photos/{$p3->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame([$p1->id, $p3->id, $p2->id], $model->photos()->pluck('id')->all());

        // Главное фото — ★ ставит первым.
        $this->actingAs($admin)->post("/pro/catalog/photos/{$p2->id}/main")->assertRedirect();
        $this->assertSame([$p2->id, $p1->id, $p3->id], $model->photos()->pluck('id')->all());

        // Первое выше не уходит.
        $this->actingAs($admin)->post("/pro/catalog/photos/{$p2->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame($p2->id, $model->photos()->first()->id);

        $o1 = DeviceOffer::create(['device_model_id' => $model->id, 'url' => 'https://a.test/1', 'sort_order' => 1]);
        $o2 = DeviceOffer::create(['device_model_id' => $model->id, 'url' => 'https://a.test/2', 'sort_order' => 2]);

        $this->actingAs($admin)->post("/pro/catalog/offers/{$o2->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame([$o2->id, $o1->id], $model->offers()->pluck('id')->all());

        $this->actingAs($admin)->post("/pro/catalog/models/{$model->id}/offers", ['url' => 'https://a.test/3'])->assertRedirect();
        $this->assertSame(3, (int) DeviceOffer::where('url', 'https://a.test/3')->value('sort_order'));

        $this->actingAs($admin)->get("/pro/catalog/models?category={$category->id}&model={$model->id}")
            ->assertOk()
            ->assertSeeInOrder(['Сделать главным', 'https://a.test/2', 'https://a.test/1', 'https://a.test/3']);
    }

    public function test_panel_and_data_permissions_are_checked(): void
    {
        $role = Role::create(['title' => 'Каталог-наблюдатель']);
        $open = \App\Models\Action::whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
            ->where('name', 'open')->firstOrFail();
        $catalogRead = \App\Models\Action::whereHas('type', fn ($q) => $q->where('name', 'catalog'))
            ->where('name', 'read')->firstOrFail();
        $catalogPanel = Resource::where('object_key', 'catalog')->firstOrFail();

        $user = User::factory()->create(['login' => 'viewer']);
        $user->roles()->attach($role->id);

        // Без прав вообще — 403 на страницу каталога.
        $this->actingAs($user)->get('/pro/catalog')->assertForbidden();

        // Право на данные без панели — всё ещё 403.
        \App\Models\RolePermission::create([
            'role_id' => $role->id,
            'resource_type_id' => $catalogRead->resource_type_id,
            'resource_id' => null,
            'action_id' => $catalogRead->id,
        ]);
        $this->actingAs($user)->get('/pro/catalog')->assertForbidden();

        // Панель + чтение — просмотр открыт, изменения запрещены.
        \App\Models\RolePermission::create([
            'role_id' => $role->id,
            'resource_type_id' => $open->resource_type_id,
            'resource_id' => $catalogPanel->id,
            'action_id' => $open->id,
        ]);
        $this->actingAs($user)->get('/pro/catalog')->assertOk();
        $this->actingAs($user)->get('/pro/catalog/models')->assertOk();
        $this->actingAs($user)->post('/pro/catalog/categories', ['title' => 'Нельзя'])->assertForbidden();
        $this->actingAs($user)->postJson('/pro/catalog/offers/preview', ['url' => 'https://ozon.ru/'])->assertForbidden();
        $this->actingAs($user)->getJson('/pro/catalog/dev/ozon')->assertForbidden();
        $this->assertDatabaseCount('catalog_categories', 0);
    }
}
