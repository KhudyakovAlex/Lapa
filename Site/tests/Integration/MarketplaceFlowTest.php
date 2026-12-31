<?php

namespace Tests\Integration;

use App\Models\CatalogCategory;
use App\Models\DeviceOffer;
use App\Models\MarketplacePurchase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketplaceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (getenv('LAPA_PURCHASE_FLOW') !== '1') {
            $this->markTestSkipped('Запустите npm run test:purchase-flow.');
        }
        // До запуска миграций убеждаемся, что работаем только в памяти.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    private function reply(array $data): void
    {
        fwrite(STDOUT, '@lapa '.json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
    }

    public function test_orders_through_receipt_into_stock(): void
    {
        $this->seed(AccessSeeder::class);
        $owner = User::where('login', 'admin')->firstOrFail();
        $other = User::factory()->create();
        $other->roles()->attach(Role::where('is_system', true)->value('id'));
        $users = [$owner->id => $owner, $other->id => $other];
        $model = CatalogCategory::create(['title' => 'Датчики'])->models()->create(['title' => 'Движение Zigbee']);
        foreach ([
            'ozon' => 'https://ozon.ru/product/sensor-123/',
            'wb' => 'https://www.wildberries.ru/catalog/123/detail.aspx?size=456',
            'aliexpress' => 'https://aliexpress.ru/item/123.html?sku_id=456',
        ] as $shop => $url) {
            DeviceOffer::create(['device_model_id' => $model->id, 'shop' => $shop, 'url' => $url]);
        }

        // Node передаёт запросы Pro прямо тестовому клиенту Laravel через два канала
        // процесса. Нет HTTP-сервера, подключения к запущенному Pro и сохранённых заказов.
        $warehouse = Warehouse::create(['title' => 'Склад', 'address' => 'Дом', 'latitude' => 57, 'longitude' => 39]);
        $this->reply(['warehouse' => $warehouse->id, 'owner' => $owner->id, 'other' => $other->id, 'today' => now('Europe/Moscow')->toDateString()]);
        while (($line = fgets(STDIN)) !== false) {
            $call = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey($call['user'], $users);
            $this->assertMatchesRegularExpression('~^/pro/marketplaces(?:/[a-z0-9-]+)*$~D', $call['path']);
            $this->actingAs($users[$call['user']]);
            $response = isset($call['body'])
                ? $this->postJson($call['path'], $call['body'])
                : $this->get($call['path'], ['Accept' => 'application/json']);
            $this->reply(['status' => $response->getStatusCode(), 'body' => $response->getContent()]);
        }

        $this->assertDatabaseCount('marketplace_purchases', 3);
        $this->assertDatabaseCount('device_instances', 6);
        $this->assertDatabaseCount('device_instance_events', 14);
        $this->assertDatabaseCount('marketplace_status_events', 3);
        $this->assertDatabaseMissing('marketplace_purchases', ['product_id' => '987']);
        $repeat = MarketplacePurchase::where('user_id', $owner->id)->where('quantity', 2)->sole();
        $this->assertSame($repeat->shop !== 'wb', (bool) $repeat->automatic);
        $this->assertSame($owner->id, $repeat->user_id);
        $this->assertSame(2, $repeat->quantity);
        $this->assertSame(2, $repeat->units_per_pack);
        $this->assertEquals(300.02, $repeat->confirmed_amount);
        $this->assertSame([7501, 7501, 7500, 7500], $repeat->instances
            ->map(fn ($unit) => (int) round($unit->unit_cost * 100))->all());
        foreach ($repeat->instances as $unit) {
            $received = $unit->purchase_unit <= 2;
            $this->assertSame(['ordered', 'incoming', $received ? 'stored' : 'cancelled'],
                $unit->events()->reorder('id')->pluck('status')->all());
            $this->assertSame($received ? 'Полка 1' : null, $unit->location);
        }
        $foreign = MarketplacePurchase::where('user_id', $other->id)->sole();
        $this->assertSame($repeat->line_key, $foreign->line_key);
        $this->assertNull($foreign->units_per_pack);
        $this->assertSame(0, $foreign->status_revision);
        $this->assertFalse($foreign->instances()->exists());
    }
}
