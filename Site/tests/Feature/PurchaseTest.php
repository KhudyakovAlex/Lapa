<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\DeviceInstance;
use App\Models\DeviceOffer;
use App\Models\MarketplacePurchase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    private MarketplacePurchase $purchase;

    private array $batch = ['units_per_pack' => 3, 'amount' => '100,01', 'occurred_on' => '2025-01-02'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $model = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа']);
        $key = (string) Str::uuid();
        $this->post('/pro/marketplaces', ['shop' => 'ozon', 'name' => 'Мой аккаунт', 'connection_key' => $key]);
        $this->postJson('/pro/marketplaces/1/purchases', ['connection_key' => $key, 'rows' => [[
            'line_key' => str_repeat('a', 64), 'order_number' => '987654321-123', 'device_model_id' => $model->id,
            'quantity' => 2, 'price' => '52.55', 'seller' => 'Фабрика', 'title' => 'Лампы в наборе',
        ]]])->assertOk();
        $this->purchase = MarketplacePurchase::firstOrFail();
        $this->path = '/pro/marketplaces/purchases/'.$this->purchase->id;
    }

    public function test_order_creates_exact_batch_once_and_preserves_cost_and_privacy(): void
    {
        $path = $this->path;
        $this->get('/pro/marketplaces')->assertOk()->assertSee($path);
        $this->get($path)->assertOk()->assertSee('105.10')->assertSee('987654321-123');
        foreach ([['units_per_pack' => 0], ['units_per_pack' => 5001], ['amount' => '100.123'],
            ['amount' => '-12'], ['amount' => '999999999.99'], ['occurred_on' => '2999-01-01']] as $invalid) {
            $this->postJson("$path/units", $invalid + $this->batch)->assertUnprocessable();
        }
        $this->assertDatabaseCount('device_instances', 0);
        $this->post("$path/units", $this->batch)->assertRedirect($path);
        $this->post("$path/units", $this->batch)->assertRedirect($path);
        $this->postJson("$path/units", ['amount' => '111'] + $this->batch)->assertUnprocessable();
        $this->assertDatabaseCount('device_instances', 6);
        $this->assertDatabaseCount('device_instance_events', 6);
        $this->assertNotNull($this->purchase->model->archived_at);
        $this->get($path)->assertOk()->assertSee('Лампа · В архиве');
        $this->get('/pro/marketplaces')->assertOk()->assertSee('Лампа · В архиве');
        $units = $this->purchase->instances;
        $this->assertSame([1667, 1667, 1667, 1667, 1667, 1666],
            $units->map(fn ($unit) => (int) round($unit->unit_cost * 100))->all());
        $this->assertSame(range(1, 6), $units->pluck('purchase_unit')->all());
        $this->assertDatabaseHas('device_instance_events', ['actor' => 'admin', 'occurred_on' => '2025-01-02', 'status' => 'ordered']);
        $first = $units->first();
        $this->get("/pro/instances/$first->id")->assertOk()->assertSee('Открыть закупку');
        $this->get($path)->assertOk()->assertSee(DeviceInstance::number($first->id))->assertSee('Принять на склад')
            ->assertSeeInOrder(['data-scan', 'data-movement', 'data-stage="ordered"', 'data-number="LAPA-00000001"'], false);
        $this->get('/pro/instances')->assertOk()->assertSee('Закупка №')->assertDontSee('987654321-123')->assertDontSee('Мой аккаунт');
        $warehouse = Warehouse::create(['title' => 'Основной', 'address' => 'Тест, д. 1', 'latitude' => 57, 'longitude' => 40]);
        $this->put("/pro/instances/$first->id", ['revision' => 1, 'status' => 'stored', 'warehouse_id' => $warehouse->id, 'occurred_on' => '2025-01-03',
            'supplier' => 'Другой', 'purchase_order' => 'Другой', 'unit_cost' => '888'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('device_instances', ['id' => $first->id, 'unit_cost' => 16.67, 'supplier' => 'Фабрика', 'status' => 'stored']);
    }

    public function test_order_links_in_both_cards_are_private_and_retain_leading_zeroes(): void
    {
        $this->post($this->path.'/units', $this->batch)->assertRedirect();
        $unit = '/pro/instances/'.$this->purchase->instances()->firstOrFail()->id;
        $connection = DB::table('marketplace_accounts')->value('connection_key');
        foreach ([
            ['ozon', '1234-0007', 'https://www.ozon.ru/my/orderdetails/?orderNumber=1234-0007'],
            ['aliexpress', '00012345678901234567', 'https://aliexpress.ru/order-list/00012345678901234567'],
            ['wb', null, 'https://www.wildberries.ru/lk/myorders/delivery'],
        ] as [$shop, $number, $url]) {
            DB::table('marketplace_accounts')->where('id', 1)->update(['shop' => $shop]);
            $this->purchase->forceFill(['shop' => $shop, 'order_number' => $number])->save();
            foreach ([$this->path, $unit] as $path) {
                $card = $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                    ->assertSee('href="'.$url.'" target="_blank" rel="noopener noreferrer"', false);
                if ($shop === 'wb') {
                    $card->assertSee('data-wb-line="'.$this->purchase->line_key.'"', false)
                        ->assertSee('data-wb-account="'.$connection.'"', false);
                } else {
                    $card->assertDontSee('data-wb-line')->assertDontSee($connection);
                }
            }
        }

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('is_system', true)->value('id'));
        $this->actingAs($viewer->fresh())->get($this->path)->assertNotFound();
        $this->get($unit)->assertOk()->assertDontSee('Открыть закупку')->assertDontSee('wildberries.ru')
            ->assertDontSee('Мой аккаунт')->assertDontSee($connection)->assertDontSee($this->purchase->line_key);
    }

    public function test_invalid_numbers_and_disconnected_accounts_cannot_create_links(): void
    {
        foreach (['', '12-34?test=1', '123', "123-4\n", '//example.org'] as $number) {
            $this->assertNull($this->purchase->forceFill(['order_number' => $number])->orderLink());
        }
        $this->post($this->path.'/units', $this->batch)->assertRedirect();
        $unit = '/pro/instances/'.$this->purchase->instances()->firstOrFail()->id;
        $this->delete('/pro/marketplaces/1')->assertRedirect();
        $this->get($this->path)->assertOk()->assertSee('987654321-123')->assertDontSee('orderdetails');
        $this->get($unit)->assertOk()->assertSee('Открыть закупку')->assertDontSee('orderdetails');
    }

    public function test_large_batch_spans_multiple_insert_chunks_and_receipt_pages(): void
    {
        $path = $this->path;
        $this->post("$path/units", ['units_per_pack' => 251, 'amount' => '502.01'] + $this->batch)->assertRedirect($path);
        $this->assertDatabaseCount('device_instances', 502);
        $this->assertDatabaseCount('device_instance_events', 502);
        $first = $this->purchase->instances()->firstOrFail();
        $last = $this->purchase->instances()->where('purchase_unit', 502)->firstOrFail();
        $this->assertEquals(1.01, $first->unit_cost);
        $this->assertEquals(1, $last->unit_cost);
        $this->get("$path?page=6")->assertOk()->assertSee(DeviceInstance::number($last->id))
            ->assertDontSee(DeviceInstance::number($first->id));
        $this->assertSame('ordered', $last->events()->value('status'));
    }

    public function test_partial_receipt_cancellation_and_return_are_atomic_and_revision_checked(): void
    {
        $path = $this->path;
        $this->post("$path/units", $this->batch);
        [$a, $b, $c] = $this->purchase->instances;
        $url = "$path/movement";
        $move = fn ($units, $stage, $extra = []) => $this->postJson($url, $extra + [
            'units' => $units, 'status' => $stage, 'occurred_on' => '2025-01-03',
        ]);
        $move([$a->id => 1, $b->id => 1], 'incoming', ['tracking' => 'BOX-1'])->assertRedirect();
        $move([$a->id => 2, $b->id => 2], 'stored')->assertJsonValidationErrors('warehouse_id');
        $this->assertSame('incoming', $b->refresh()->status);
        $warehouse = Warehouse::create(['title' => 'Основной', 'address' => 'Тест, д. 1', 'latitude' => 57, 'longitude' => 40]);
        $move([$a->id => 2, $b->id => 1], 'stored', ['warehouse_id' => $warehouse->id])->assertJsonValidationErrors('revision');
        $move([$a->id => 2], 'stored', ['warehouse_id' => $warehouse->id, 'occurred_on' => '2025-01-01'])->assertJsonValidationErrors('occurred_on');
        $this->assertSame(2, $a->refresh()->revision);
        $move([$a->id => 2], 'stored', ['location' => 'Полка 1', 'warehouse_id' => $warehouse->id])->assertRedirect();
        $this->assertSame($warehouse->id, $a->refresh()->warehouse_id);
        $this->get($path)->assertOk()->assertSee('Основной · Полка 1');
        $move([$b->id => 2], 'cancelled')->assertRedirect();
        $move([$a->id => 3], 'cancelled')->assertUnprocessable();
        $move([$b->id => 3], 'stored')->assertUnprocessable();
        $move([$c->id => 1], 'supplier_return')->assertUnprocessable();
        $move([$a->id => 3], 'supplier_return')->assertRedirect();
        $this->assertSame('supplier_return', $a->refresh()->status);
        $this->assertNull($a->warehouse_id);
        $this->assertSame('cancelled', $b->refresh()->status);
        $this->assertSame('ordered', $c->refresh()->status);
        $this->assertDatabaseHas('device_instance_events', ['device_instance_id' => $a->id,
            'tracking' => 'BOX-1', 'status' => 'stored', 'location' => 'Полка 1']);
        $this->putJson("/pro/instances/$b->id", ['status' => 'stored', 'occurred_on' => '2025-01-03', 'revision' => 3])
            ->assertUnprocessable();
        $this->assertDatabaseCount('device_instances', 6);
        $this->assertDatabaseCount('device_instance_events', 11);
        $this->get($path)->assertSee('Осталось 4 шт. на 66,67 ₽');
    }

    public function test_repeat_requires_owner_consent_exact_catalog_and_active_order(): void
    {
        $this->purchase->product_id = '123';
        $this->purchase->save();
        $model = $this->purchase->device_model_id;
        $offer = DeviceOffer::create(['device_model_id' => $model, 'shop' => 'ozon', 'url' => 'https://ozon.ru/product/lamp-123/']);
        $this->post($this->path.'/units', $this->batch)->assertSessionHasNoErrors();
        $this->get($this->path)->assertOk()->assertSee('Разрешить автосоздание');
        $base = '/pro/marketplaces/1';
        $key = DB::table('marketplace_accounts')->value('connection_key');
        $this->getJson("$base/purchases")->assertJsonPath('rules.0.units_per_pack', 3)->assertJsonPath('rules.0.trusted', false);
        $row = ['line_key' => str_repeat('b', 64), 'order_number' => '123-9', 'title' => 'Лампы в наборе',
            'seller' => 'Фабрика', 'quantity' => 2, 'price' => '30.01', 'product_id' => '123', 'status' => 'В пути'];
        $sync = fn ($changes = []) => $this->postJson("$base/reconcile", ['connection_key' => $key, 'rows' => [$changes + $row]]);
        $sync()->assertOk()->assertJsonCount(0, 'created');
        $this->post($this->path.'/repeats', ['enabled' => 1, 'source' => 1])->assertSessionHasNoErrors();
        $this->getJson("$base/purchases")->assertJsonPath('rules.0.trusted', true);
        $sync(['device_model_id' => $model])->assertUnprocessable();
        foreach ([['variant' => '999'], ['seller' => 'Другой'], ['title' => 'Другое'], ['status' => 'Отменён'],
            ['status' => 'Получен'], ['quantity' => 5000], ['price' => null]] as $change) {
            $sync($change)->assertOk()->assertJsonCount(0, 'created');
        }
        $other = (string) Str::uuid();
        $this->post('/pro/marketplaces', ['shop' => 'ozon', 'name' => 'Дом', 'connection_key' => $other]);
        $this->postJson('/pro/marketplaces/2/reconcile', ['connection_key' => $other, 'rows' => [$row]])->assertOk()->assertJsonCount(0, 'created');
        $this->postJson("$base/reconcile", ['connection_key' => $other, 'rows' => [$row]])->assertNotFound();
        $sync()->assertOk()->assertJsonCount(1, 'created');
        $sync()->assertOk()->assertJsonCount(0, 'created');
        $this->assertDatabaseCount('device_instances', 12);
        $this->assertDatabaseHas('marketplace_purchases', ['automatic' => true, 'confirmed_amount' => 60.02]);
        $this->assertSame(6, DeviceInstance::where('status', 'incoming')->count());
        $third = ['line_key' => str_repeat('c', 64), 'order_number' => '123-10'];
        $another = CatalogCategory::first()->models()->create(['title' => 'Иная модель']);
        $ambiguous = DeviceOffer::create(['device_model_id' => $another->id, 'shop' => 'ozon', 'url' => $offer->url.'?x=1']);
        $sync($third)->assertJsonCount(0, 'created');
        $ambiguous->delete();
        $this->post('/pro/marketplaces/purchases/2/repeats', ['enabled' => 0, 'source' => 1])->assertSessionHasNoErrors();
        $sync($third)->assertJsonCount(0, 'created');
        $this->postJson("$base/purchases", ['connection_key' => $key, 'rows' => [$third + $row + ['device_model_id' => $model]]])->assertOk();
        $this->get('/pro/marketplaces/purchases/3')->assertSee('По прошлой закупке — 3 шт.');
        $this->post('/pro/marketplaces/purchases/3/units', ['units_per_pack' => 1] + $this->batch)->assertSessionHasNoErrors();
        $this->getJson("$base/purchases")->assertJsonPath('rules.0.conflict', true);
        $this->postJson($this->path.'/repeats', ['enabled' => 1, 'source' => 1])->assertUnprocessable();
    }

    public function test_observations_do_not_change_stock_and_amount_review_is_versioned(): void
    {
        $this->post($this->path.'/units', $this->batch);
        $key = DB::table('marketplace_accounts')->value('connection_key');
        $check = fn ($revision, $amount, $quantity = 2) => $this->postJson('/pro/marketplaces/1/reconcile', [
            'connection_key' => $key, 'observations' => [['line_key' => $this->purchase->line_key,
                'review_revision' => $revision, 'amount' => $amount, 'quantity' => $quantity]],
        ])->assertOk();
        $review = fn ($revision, $accept) => $this->postJson($this->path.'/amount', ['accept' => $accept, 'review_revision' => $revision]);
        $check(0, '90.01');
        $check(0, '777');
        $this->get('/pro/marketplaces')->assertOk()->assertSee('Проверить расхождения')->assertSee('90,01');
        $this->assertEquals(100.01, $this->purchase->refresh()->confirmed_amount);
        $review(0, true)->assertUnprocessable();
        $review(1, true)->assertRedirect();
        $this->assertEquals(90.01, $this->purchase->refresh()->confirmed_amount);
        $this->assertEquals(15.01, $this->purchase->instances()->first()->unit_cost);
        $this->assertSame(6, DeviceInstance::where('revision', 2)->count());
        $this->assertDatabaseCount('marketplace_amount_events', 1);
        $check(2, '45', 1);
        $review(3, true)->assertUnprocessable();
        $this->get($this->path)->assertSee('На площадке 1 уп.')->assertDontSee('Применить сумму');
        $this->post($this->path.'/movement', ['units' => [1 => 2, 2 => 2, 3 => 2], 'status' => 'cancelled',
            'occurred_on' => '2025-01-03'])->assertSessionHasNoErrors();
        $review(3, true)->assertUnprocessable();
        $review(3, false)->assertRedirect();
        $check(4, '45', 1);
        $this->get($this->path)->assertSee('Осталось 3 шт. на 45,00 ₽')->assertDontSee('Проверить расхождения');
        $this->postJson('/pro/marketplaces/1/tracking', ['connection_key' => $key, 'rows' => [
            ['line_key' => $this->purchase->line_key, 'status_revision' => 0, 'status' => 'Заказ отменён'],
        ]])->assertOk();
        $this->get('/pro/marketplaces')->assertSee('Площадка сообщает об отмене');
        $this->assertSame(3, DeviceInstance::where('status', 'ordered')->count());
    }

    public function test_purchase_stays_private_and_other_units_cannot_be_moved(): void
    {
        $path = $this->path;
        $this->delete('/pro/marketplaces/1');
        $this->post("$path/units", $this->batch)->assertRedirect($path);
        $other = $this->purchase->model->instances()->create(['status' => 'ordered']);
        $this->postJson("$path/movement", ['units' => [$other->id => 1], 'status' => 'stored'] + $this->batch)->assertNotFound();
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get($path)->assertForbidden();
        $this->post("$path/units", $this->batch)->assertForbidden();
        $viewer->roles()->attach(Role::where('is_system', true)->value('id'));
        $this->actingAs($viewer->fresh())->get($path)->assertNotFound();
        $this->postJson("$path/repeats", ['enabled' => 1, 'source' => 1])->assertNotFound();
        $this->postJson("$path/amount", ['accept' => true, 'review_revision' => 0])->assertNotFound();
        $this->post("$path/units", $this->batch)->assertNotFound();
        $this->post("$path/movement")->assertNotFound();
        $this->get('/pro/instances/'.$this->purchase->instances()->first()->id)->assertOk()->assertDontSee('Открыть закупку');
        $this->get('/pro/instances')->assertOk()->assertDontSee('Мой аккаунт')->assertDontSee('987654321-123');
    }

    public function test_correction_keeps_existing_labels_cost_and_history(): void
    {
        $other = CatalogCategory::create(['title' => 'Другое'])->models()->create(['title' => 'Датчик']);
        $data = ['review_revision' => 0, 'quantity' => 2, 'device_model_id' => $other->id, 'reason' => 'Уточнена упаковка'];
        $this->post($this->path.'/correct', $data)->assertSessionHasNoErrors();
        $this->assertSame($other->id, $this->purchase->refresh()->device_model_id);
        $this->post($this->path.'/units', $this->batch)->assertSessionHasNoErrors();
        $original = $this->purchase->instances()->pluck('id')->all();
        $this->post($this->path.'/correct', ['review_revision' => 1, 'quantity' => 3, 'units_per_pack' => 2] + $data)->assertSessionHasNoErrors();
        $this->assertSame($original, $this->purchase->instances()->pluck('id')->all());
        $this->post($this->path.'/correct', ['review_revision' => 2, 'quantity' => 1, 'units_per_pack' => 4] + $data)->assertSessionHasNoErrors();
        $this->assertSame(4, $this->purchase->instances()->count());
        $this->assertDatabaseCount('device_instances', 6);
        $this->post($this->path.'/correct', ['review_revision' => 3, 'quantity' => 5, 'units_per_pack' => 1] + $data)->assertSessionHasNoErrors();
        $this->assertSame(5, $this->purchase->instances()->count());
        $this->assertEqualsWithDelta(100.01, $this->purchase->instances()->sum('unit_cost'), 0.001);
        $this->get($this->path)->assertOk()->assertSee('Уточнена упаковка');
    }

    public function test_disconnected_history_protects_owner_from_duplicate_import(): void
    {
        $this->delete('/pro/marketplaces/1')->assertRedirect();
        $key = (string) Str::uuid();
        $this->post('/pro/marketplaces', ['shop' => 'ozon', 'name' => 'Основной', 'connection_key' => $key]);
        $row = $this->purchase->only(['line_key', 'device_model_id', 'order_number', 'quantity', 'title']);
        $this->postJson('/pro/marketplaces/2/purchases', ['connection_key' => $key, 'rows' => [$row]])->assertJsonValidationErrors('rows');
        $this->assertDatabaseCount('marketplace_purchases', 1);
    }
}
