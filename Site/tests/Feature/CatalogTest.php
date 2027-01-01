<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use App\Models\DevicePhoto;
use App\Models\Resource;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\OfferParser;
use Database\Seeders\AccessSeeder;
use Database\Seeders\HubPartSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
    }

    public function test_category_counts_include_nested_models_and_ignore_offers(): void
    {
        $root = CatalogCategory::create(['title' => 'Кнопки']);
        $child = $root->children()->create(['title' => 'В подрозетник']);
        $leaf = $child->children()->create(['title' => 'Без нуля']);
        $root->children()->create(['title' => 'Накладные']);
        $root->models()->create(['title' => 'Кнопка', 'protocol' => 'zigbee']);
        $model = $leaf->models()->create(['title' => 'Выключатель', 'protocol' => 'matter_wifi']);
        $model->offers()->create(['url' => 'https://example.org/1']);
        $model->offers()->create(['url' => 'https://example.org/2']);

        $this->actingAs(User::where('login', 'admin')->firstOrFail())
            ->get('/pro/catalog', ['X-Pro-Panel' => '1'])->assertOk()
            ->assertDontSee('data-category="'.$root->id.'" open', false)
            ->assertDontSee('data-category="'.$child->id.'" open', false)
            ->assertSeeInOrder(['popovertarget="category-actions-'.$root->id.'"', '</details>', 'id="category-actions-'.$root->id.'" popover'], false)
            ->assertSeeInOrder(['Добавить категорию', 'aria-label="Раскрыть всё"', 'aria-label="Свернуть всё"'], false)
            ->assertSeeText(['Все модели (2)', 'Кнопки (2)', 'В подрозетник (1)', 'Без нуля (1)', 'Накладные (0)']);
    }

    public function test_model_segment_defaults_to_standard_and_can_be_changed_manually(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $data = ['title' => 'Лампа', 'category_id' => $category->id, 'protocol' => 'zigbee'];
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $this->post('/pro/catalog/models', $data)->assertRedirect();
        $model = DeviceModel::where('title', 'Лампа')->firstOrFail();
        $this->assertSame('standard', $model->segment);
        $path = "/pro/catalog/models/{$model->id}";
        foreach (['standard', 'premium'] as $segment) {
            $this->put($path, $data + ['segment' => $segment])->assertSessionHasNoErrors();
            $this->assertSame($segment, $model->fresh()->segment);
            $this->get("/pro/catalog/models?model={$model->id}", ['X-Pro-Panel' => '1'])
                ->assertOk()->assertSee('data-segment-filter', false)
                ->assertSee('data-segment="'.$segment.'"', false)
                ->assertSee('class="badge segment-'.$segment.'"', false)
                ->assertDontSee('value="economy"', false)
                ->assertSee('value="'.$segment.'" selected', false);
        }
        $this->put($path, $data + ['segment' => 'economy'])->assertSessionHasErrors('segment');
        $this->put($path, $data + ['segment' => 'other'])->assertSessionHasErrors('segment');
        $this->put($path, $data)->assertSessionHasNoErrors();
        $this->assertSame('premium', $model->fresh()->segment);
    }

    public function test_migration_moves_economy_models_to_standard(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $economy = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee', 'segment' => 'economy']);
        $premium = $category->models()->create(['title' => 'Бра', 'protocol' => 'zigbee', 'segment' => 'premium']);

        $migration = require database_path('migrations/2026_12_31_000001_merge_economy_into_standard.php');
        $migration->up();

        $this->assertSame('standard', $economy->refresh()->segment);
        $this->assertSame('premium', $premium->refresh()->segment);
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

    public function test_model_table_shows_independent_offer_minimums_and_counts(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $lamp = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $lamp->offers()->create(['url' => 'https://example.org/1', 'price' => '1290.50', 'delivery_from' => 5]);
        $lamp->offers()->create(['url' => 'https://example.org/2', 'price' => '1500', 'delivery_from' => 2, 'delivery_to' => 4]);
        $lamp->offers()->create(['url' => 'https://example.org/3']);
        $light = $category->models()->create(['title' => 'Бра', 'protocol' => 'zigbee']);
        $light->offers()->create(['url' => 'https://example.org/4', 'delivery_from' => 0]);
        $category->models()->create(['title' => 'Люстра', 'protocol' => 'zigbee']);

        $this->actingAs(User::where('login', 'admin')->firstOrFail())
            ->get('/pro/catalog/models?category='.$category->id)->assertOk()
            ->assertDontSee('<th>Категория</th>', false)
            ->assertDontSee('<th>Описание</th>', false)
            ->assertSee('data-sort="number">Мин. цена', false)
            ->assertSee('data-value="1290.50">1 290,50 ₽', false)
            ->assertSeeInOrder([
                'Предложений', 'Мин. цена', 'Мин. срок',
                'Лампа', 'class="offer-count">3</span>', '>1 290,50 ₽</td>', '>2 дн.</td>',
                'Бра', 'class="offer-count">1</span>', '>—</td>', '>0 дн.</td>',
                'Люстра', 'class="offer-count">0</span>', '>—</td>', '>—</td>',
            ], false);
    }

    public function test_model_table_links_each_marketplace_logo_to_its_cheapest_offer(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Бра', 'protocol' => 'matter_wifi']);
        foreach ([
            'ozon.ru/1' => null,
            'www.ozon.ru/2' => '1000.00',
            'ozon.ru/3' => '900.50',
            'wildberries.ru/4' => '800.00',
            'aliexpress.ru/5' => null,
            'aliexpress.ru/6' => null,
            'example.org/7' => '700.00',
        ] as $url => $price) {
            $model->offers()->create(['url' => 'https://'.$url, 'price' => $price]);
        }
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $response = $this->get('/pro/catalog/models?category='.$category->id)->assertOk()
            ->assertSee('data-value="Matter по Wi-Fi"', false)
            ->assertSee('data-value="7"', false)
            ->assertSee('example.org');
        $table = explode('</table>', $response->getContent())[0];
        foreach (['matter_wifi' => 'Matter по Wi-Fi', 'ozon' => 'Ozon', 'wb' => 'Wildberries', 'aliexpress' => 'AliExpress'] as $key => $name) {
            $this->assertFileExists(public_path("logos/{$key}.svg"));
            $this->assertSame(1, substr_count($table, "logos/{$key}.svg"));
            $this->assertStringContainsString('alt="'.$name.'"', $table);
        }
        foreach (['ozon' => 'ozon.ru/3', 'wb' => 'wildberries.ru/4', 'aliexpress' => 'aliexpress.ru/5'] as $key => $url) {
            $pattern = '~<a href="https://'.preg_quote($url, '~').'" target="_blank" rel="noopener noreferrer">\s*<img[^>]+/logos/'.$key.'\.svg"~';
            $this->assertMatchesRegularExpression($pattern, $table);
        }
    }

    public function test_model_offer_summary_preserves_zero_counts_and_stable_price_ties(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $model->offers()->create(['url' => 'https://ozon.ru/1', 'price' => '100', 'reviews_count' => 0]);
        $model->offers()->create(['url' => 'https://ozon.ru/2', 'price' => '100', 'rating' => 4]);
        $model->offers()->create(['url' => 'https://example.org/3', 'price' => '90', 'rating' => 5]);

        $this->assertSame([
            'minPrice' => '90.00', 'minDays' => null, 'rating' => '5.00',
            'reviewCount' => 0, 'knownReviews' => 1, 'links' => ['ozon' => 'https://ozon.ru/1'],
        ], $model->offerSummary());
    }

    public function test_model_panel_revalidates_current_content_before_skipping_the_body(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $url = '/pro/catalog/models';
        $headers = ['X-Pro-Panel' => '1'];
        $response = $this->get($url, $headers)->assertOk()->assertHeader('ETag');
        $headers['If-None-Match'] = $response->headers->get('ETag');
        $this->get($url, $headers)->assertStatus(304)->assertContent('');

        $model->offers()->create(['url' => 'https://example.org/1', 'price' => '321']);
        $updated = $this->get($url, $headers)->assertOk()->assertSee('321,00 ₽');
        $this->assertNotSame($headers['If-None-Match'], $updated->headers->get('ETag'));
        $this->get($url, ['If-None-Match' => $updated->headers->get('ETag')])->assertOk()->assertSee('workspace');
    }

    public function test_repeated_model_list_skips_blade_but_checks_stock_session_and_messages(): void
    {
        $this->seed(HubPartSeeder::class);
        $category = CatalogCategory::where('hub_part_key', 'board')->sole();
        $model = $category->models()->create(['title' => 'Плата']);
        $this->actingAs(User::where('login', 'admin')->sole());
        $url = '/pro/catalog/models?category='.$category->id;
        $headers = ['X-Pro-Panel' => '1'];
        $first = $this->get($url, $headers)->assertOk()->assertSee('Ожидается 0');
        $headers['If-None-Match'] = $first->headers->get('ETag');
        $renders = 0;
        view()->composer('pro.catalog.models_index', function () use (&$renders) {
            $renders++;
        });
        $this->get($url, $headers)->assertStatus(304);
        $this->assertSame(0, $renders);
        $model->instances()->create(['status' => 'ordered']);
        $changed = $this->get($url, $headers)->assertOk()->assertSee('Ожидается 1');
        $headers['If-None-Match'] = $changed->headers->get('ETag');
        $this->withSession(['status' => 'Готово'])->get($url, $headers)->assertOk()->assertSee('Готово');
        session()->forget('status');
        session()->regenerateToken();
        $this->get($url, $headers)->assertOk()->assertSee(session()->token());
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
        $this->assertSame(1, substr_count($response->getContent(), '<template data-model-actions>'));
        $this->assertSame(9, substr_count($response->getContent(), 'data-move="'));
        $this->assertSame(1, substr_count($response->getContent(), ' data-first '));
        $this->assertSame(1, substr_count($response->getContent(), ' data-last '));
        $this->assertSame(8, substr_count($response->getContent(), '<template data-card='));
        $this->assertSame(1, substr_count($response->getContent(), '<template data-category-options>'));
        $this->assertSame(8, substr_count($response->getContent(), 'data-category-id='));
        $response->assertSeeInOrder(['Модель «Лампа 1»', 'https://example.org/1', 'Модель «Лампа 2»', 'https://example.org/2'])
            ->assertDontSee('Модель «Лампа 9»')->assertSee('Лампа 9');
    }

    public function test_cached_rows_reuse_no_session_fields_and_follow_changes_to_models_and_photos(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        foreach (range(1, 41) as $number) {
            $model = $category->models()->create(['title' => "Лампа $number", 'protocol' => 'zigbee']);
        }
        $this->actingAs(User::where('login', 'admin')->sole());
        $url = '/pro/catalog/models';
        $headers = ['X-Pro-Panel' => '1'];
        $renders = 0;
        view()->composer('pro.catalog._model_rows', function () use (&$renders) {
            $renders++;
        });
        $first = $this->get($url, $headers)->assertOk()->assertSee('Лампа 41');
        $previousToken = session()->token();
        session()->regenerateToken();
        $this->get($url, $headers)->assertOk()->assertSee(session()->token())->assertDontSee($previousToken);
        $this->assertSame(1, $renders);

        $headers['If-None-Match'] = $first->headers->get('ETag');
        $model->update(['title' => 'Другая лампа']);
        $updated = $this->get($url, $headers)->assertOk()->assertSee('Другая лампа')->assertDontSee('Лампа 41');
        $headers['If-None-Match'] = $updated->headers->get('ETag');
        $model->photos()->create(['path' => 'uploads/catalog/new-lamp.jpg']);
        $this->get($url, $headers)->assertOk()->assertSee('class="model-thumb" src="'.asset('uploads/catalog/new-lamp.jpg'), false);
        $this->assertSame(3, $renders);
    }

    public function test_model_lists_read_protocols_once_per_request(): void
    {
        $category = CatalogCategory::create(['title' => 'Датчики']);
        foreach (range(1, 10) as $number) {
            $category->models()->create(['title' => "Датчик $number", 'protocol' => 'zigbee']);
        }
        $this->actingAs(User::where('login', 'admin')->sole());
        $db = $category->getConnection();
        foreach (['/pro/catalog/models', '/pro/instances/create', '/pro/catalog/dev/ozon'] as $url) {
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->get($url, ['X-Pro-Panel' => '1'])->assertOk()->assertSee('Zigbee');
            $db->disableQueryLog();
            $this->assertCount(1, collect($db->getQueryLog())->filter(fn ($row) => str_contains($row['query'], 'device_protocols')), $url);
        }
    }

    public function test_last_offer_removes_unused_model_and_its_photos_but_keeps_category(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Лампа']);
        $first = $model->offers()->create(['url' => 'https://example.org/1']);
        $last = $model->offers()->create(['url' => 'https://example.org/2']);
        $path = 'uploads/catalog/'.bin2hex(random_bytes(12)).'.jpg';
        UploadedFile::fake()->create('lamp.jpg')->move(public_path('uploads/catalog'), basename($path));
        $thumb = 'build/catalog/'.basename($path).'.webp';
        UploadedFile::fake()->create('lamp.webp')->move(public_path('build/catalog'), basename($thumb));
        $photo = $model->photos()->create(['path' => $path]);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $this->delete("/pro/catalog/offers/{$first->id}")->assertRedirect();
        $this->assertModelExists($model);
        $this->assertFileExists(public_path($path));
        $this->get('/pro/catalog/models?model='.$model->id)->assertSee('Неиспользуемая модель')->assertSee('останется в архиве')
            ->assertSeeInOrder(['class="model-thumb" src="'.asset($thumb), 'class="thumb-pop"><img src="'.asset($path)], false);
        $this->delete("/pro/catalog/offers/{$last->id}")
            ->assertRedirect(route('pro.catalog.models.index', ['category' => $category->id]));
        $this->assertModelMissing($last);
        $this->assertModelMissing($model);
        $this->assertModelMissing($photo);
        $this->assertFileDoesNotExist(public_path($path));
        $this->assertFileDoesNotExist(public_path($thumb));
        $this->assertModelExists($category);
    }

    public function test_order_and_kit_references_protect_models_after_last_offer_is_removed(): void
    {
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $category = CatalogCategory::create(['title' => 'Свет']);
        foreach (['order_items', 'kit_items'] as $table) {
            Schema::create($table, function (Blueprint $table) {
                $table->foreignId('device_model_id')->constrained('device_models')->cascadeOnDelete();
            });
            $model = $category->models()->create(['title' => 'Лампа']);
            $photo = $model->photos()->create(['path' => 'uploads/catalog/test.jpg']);
            $offer = $model->offers()->create(['url' => 'https://example.org/1']);
            DB::table($table)->insert(['device_model_id' => $model->id]);
            $this->delete("/pro/catalog/offers/{$offer->id}")->assertRedirect();
            $this->assertModelMissing($offer);
            $this->assertNotNull($model->refresh()->archived_at);
            $this->delete("/pro/catalog/models/{$model->id}")->assertSessionHas('error');
            $this->assertModelExists($model);
            $this->assertModelExists($photo);
            $this->assertDatabaseHas($table, ['device_model_id' => $model->id]);
        }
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
            {"@type":"Product","aggregateRating":{"ratingValue":4.65,"reviewCount":77,"ratingCount":85},
             "offers":{"priceCurrency":"RUB","price":"1458.50","seller":{"name":"Store","aggregateRating":{"ratingValue":98,"bestRating":100}}}}
            </script>
            <div data-widget="webDelivery">Доставка через 2–3 дня</div>
            HTML)]);
        $this->actingAs(User::where('login', 'admin')->firstOrFail())
            ->postJson('/pro/catalog/offers/preview', ['url' => 'https://www.ozon.ru/product/switch-123/'])
            ->assertOk()->assertJson([
                'shop' => 'ozon', 'price' => '1458.50', 'delivery_from' => 2, 'delivery_to' => 3,
                'rating' => 4.65, 'reviews_count' => 77, 'seller' => 'Store', 'seller_rating' => 98, 'seller_rating_percent' => 1,
            ]);
        $this->assertDatabaseCount('device_offers', 0);
    }

    public function test_offer_details_are_validated_and_summarized_per_model(): void
    {
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $path = "/pro/catalog/models/{$model->id}/offers";
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $input = ['url' => 'https://example.org/1', 'rating' => '4,85', 'reviews_count' => '1 250',
            'seller' => 'Светик', 'seller_rating' => '97,45', 'seller_rating_percent' => '1', 'sales_count' => 2500];
        $this->post($path, $input)->assertSessionHasNoErrors();
        $offer = $model->offers()->firstOrFail();
        $this->assertSame(now('Europe/Moscow')->toDateString(), $offer->checked_on->toDateString());
        $this->assertSame(2500, $offer->sales_count);
        $this->post($path, $input)->assertSessionHasErrors('url');
        $this->assertSame(1, $model->offers()->count());
        $stale = $offer->revision();
        $offer->update(['price' => 250]);
        $this->put("/pro/catalog/offers/{$offer->id}", ['revision' => $stale, 'price' => 100] + $input)->assertSessionHasErrors('revision');
        $this->assertEquals(250, $offer->fresh()->price);
        $this->post($path, ['url' => 'https://example.org/2', 'rating' => 4.9, 'reviews_count' => 5]);
        $this->post($path, ['url' => 'https://example.org/3']);
        $this->get('/pro/catalog/models?model='.$model->id)->assertOk()
            ->assertSeeInOrder(['Макс. рейтинг', 'Всего отзывов', '4,9 ★', '1 255', '4,85 ★', 'Светик', '97,45%']);
        $this->put("/pro/catalog/offers/{$offer->id}", ['revision' => $offer->fresh()->revision(), 'reviews_count' => 0, 'rating' => null] + $input)
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $offer->fresh()->reviews_count);
        $this->assertNull($offer->fresh()->rating);
        $this->post($path, ['rating' => '5,01', 'seller_rating_percent' => 0, 'reviews_count' => -1,
            'sales_count' => '2.5', 'checked_on' => '2999-01-01'] + $input)
            ->assertSessionHasErrors(['rating', 'seller_rating', 'reviews_count', 'sales_count', 'checked_on']);
    }

    public function test_ozon_reviews_match_the_requested_article(): void
    {
        Http::fake(['www.ozon.ru/*' => Http::response(<<<'HTML'
            <a href="/product/other-21911262595/reviews/">5 • 99 отзывов</a>
            <a href="/product/switch-1911262595/reviews/?sort=score">4.8 • 3 162 отзыва</a>
            HTML)]);
        $this->actingAs(User::where('login', 'admin')->firstOrFail())
            ->postJson('/pro/catalog/offers/preview', ['url' => 'https://www.ozon.ru/product/1911262595/'])
            ->assertOk()->assertJson(['rating' => 4.8, 'reviews_count' => 3162]);
    }

    public function test_marketplace_text_distinguishes_reviews_ratings_and_store_orders(): void
    {
        $parser = new OfferParser;
        $this->assertSame(['rating' => 4.9], $parser->marketplaceDetails('4,9 · 34 оценки'));
        $this->assertSame(['reviews_count' => 123], $parser->marketplaceDetails('123 отзыва'));
        $this->assertSame(['reviews_count' => 1234], $parser->marketplaceDetails('1 234 отзыва'));
        $this->assertSame(['reviews_count' => 0], $parser->marketplaceDetails('Нет отзывов'));
        $this->assertSame(['reviews_count' => 0], $parser->marketplaceDetails("Похожие товары\nОтзывы\nТовар пока без отзывов"));
        $this->assertSame(['seller_rating' => 4.8, 'seller_rating_percent' => 0],
            $parser->marketplaceDetails("4,8\nРейтинг продавца\nЗадать вопрос"));
        $this->assertSame(['rating' => 4.8, 'reviews_count' => 3162, 'seller' => 'NEYROSYNC',
            'seller_rating' => 4.8, 'seller_rating_percent' => 0],
            $parser->marketplaceDetails("4.8 • 3 162 отзыва\nМагазин\n555 подписчиков\nNEYROSYNC\nПерейти\n4.8"));
        $this->assertSame(['rating' => 4.8, 'reviews_count' => 125, 'sales_count' => 3041,
            'seller_rating' => 97.38, 'seller_rating_percent' => 1],
            $parser->marketplaceDetails("4,8 ★ · 125 отзывов\n3 041 купили\n97,38% рейтинг продавца"));
        $this->assertSame(['seller' => 'Свет', 'seller_rating' => 4.7, 'seller_rating_percent' => 0],
            $parser->marketplaceDetails("Магазин\n75 подписчиков\nС\nСвет\nПерейти\n4.7\nЗаказы\n300"));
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

    public function test_preview_preserves_open_delivery_bounds(): void
    {
        $parser = app(OfferParser::class);
        foreach (['от 3 дней' => [3, null], 'до 5 дней' => [null, 5], 'от 2 до 4 дней' => [2, 4]] as $text => $bounds) {
            $data = $parser->preview('https://ozon.ru/product/1/', 'Доставка '.$text);
            $this->assertSame($bounds, [$data['delivery_from'], $data['delivery_to']]);
        }
    }

    public function test_ozon_update_preserves_unknown_fields_and_guards_against_stale_data(): void
    {
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = $category->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
        $url = 'https://ozon.ru/product/lamp-123/?color=white';
        $offer = $model->offers()->create(['url' => $url, 'seller' => 'Лампы', 'price' => '100', 'rating' => 4.8,
            'delivery_from' => 2, 'delivery_to' => 3, 'checked_on' => '2025-01-01']);
        $base = '/pro/catalog/dev/ozon';
        $this->getJson($base.'?sku=123&check=1')->assertExactJson(['exists' => true]);
        $this->getJson($base.'?sku=23&check=1')->assertExactJson(['exists' => false]);
        $catalog = $this->getJson($base.'?sku=123')->assertJsonPath('matches.0.id', $offer->id);
        $path = $base.'/'.$model->id;
        $data = ['model' => $catalog->json('models.0'), 'offer_id' => $offer->id, 'verified' => false,
            'revision' => $catalog->json('matches.0.revision'), 'price' => '110', 'url' => 'https://www.ozon.ru/product/123/'];
        $this->postJson($path, ['seller' => 'Другой'] + $data)->assertConflict();
        $this->postJson($path, ['url' => 'https://ozon.ru/product/124/'] + $data)->assertConflict();
        $this->postJson($path, ['rating' => null] + $data)->assertOk()->assertJsonPath('updated', true);
        $offer->refresh();
        $this->assertSame('2025-01-01', $offer->checked_on->toDateString());
        $this->assertSame([$url, '110.00', '4.80', 2, 3], [$offer->url, $offer->price, $offer->rating, $offer->delivery_from, $offer->delivery_to]);
        $this->postJson($path, $data)->assertConflict();
        $data['revision'] = $this->getJson($base.'?sku=123')->json('matches.0.revision');
        $this->postJson($path, ['verified' => true] + $data)->assertUnprocessable();
        $this->postJson($path, ['verified' => true, 'delivery_from' => 4, 'delivery_to' => null] + $data)->assertOk();
        $offer->refresh();
        $this->assertSame(now('Europe/Moscow')->toDateString(), $offer->checked_on->toDateString());
        $this->assertSame([4, null], [$offer->delivery_from, $offer->delivery_to]);
        $this->assertDatabaseCount('device_offers', 1);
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
            ->assertSeeInOrder(['Лампы', 'Aqara T1', 'logos/zigbee.svg', 'Zigbee', 'logos/ozon.svg', '1 990,50 ₽', 'с 2 по 5 дн.', 'logos/wb.svg', 'wildberries.ru']);

        $offer = DeviceOffer::where('shop', 'ozon')->firstOrFail();
        $this->actingAs($admin)->put("/pro/catalog/offers/{$offer->id}", [
            'revision' => $offer->revision(),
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
        $open = Action::whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
            ->where('name', 'open')->firstOrFail();
        $catalogRead = Action::whereHas('type', fn ($q) => $q->where('name', 'catalog'))
            ->where('name', 'read')->firstOrFail();
        $catalogPanel = Resource::where('object_key', 'catalog')->firstOrFail();

        $user = User::factory()->create(['login' => 'viewer']);
        $user->roles()->attach($role->id);

        // Без прав вообще — 403 на страницу каталога.
        $this->actingAs($user)->get('/pro/catalog')->assertForbidden();

        // Право на данные без панели — всё ещё 403.
        RolePermission::create([
            'role_id' => $role->id,
            'resource_type_id' => $catalogRead->resource_type_id,
            'resource_id' => null,
            'action_id' => $catalogRead->id,
        ]);
        $this->actingAs($user)->get('/pro/catalog')->assertForbidden();

        // Панель + чтение — просмотр открыт, изменения запрещены.
        RolePermission::create([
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

        $category = CatalogCategory::create(['title' => 'Свет']);
        foreach (range(1, 40) as $number) {
            $category->models()->create(['title' => "Светильник $number"]);
        }
        $headers = ['X-Pro-Panel' => '1'];
        $admin = User::where('login', 'admin')->sole();
        $full = $this->actingAs($admin)->get('/pro/catalog/models', $headers)->assertOk()->assertSee('data-move=');
        $headers['If-None-Match'] = $full->headers->get('ETag');
        $this->actingAs($user)->get('/pro/catalog/models', $headers)
            ->assertOk()->assertSee('Светильник 40')->assertDontSee('data-move=')->assertDontSee('data-model-actions');
    }
}
