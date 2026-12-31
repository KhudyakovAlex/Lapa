<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\HubModel;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Database\Seeders\HubPartSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use LoadsMapAddress, RefreshDatabase;

    private array $fields = ['title' => 'Основной', 'address' => 'Тестовый адрес, д. 5', 'latitude' => '57.610001', 'longitude' => '39.880002'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->sole());
    }

    public function test_stored_units_and_hubs_in_assembly_must_have_a_warehouse(): void
    {
        $warehouse = Warehouse::create($this->fields);
        $model = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа']);
        $batch = ['batch_token' => (string) Str::uuid(), 'device_model_id' => $model->id, 'quantity' => 2, 'status' => 'stored',
            'occurred_on' => '2025-01-03', 'location' => 'Полка 1'];
        $this->post('/pro/instances', $batch)->assertSessionHasErrors('warehouse_id');
        $this->assertDatabaseCount('device_instances', 0);
        $this->assertDatabaseCount('device_instance_events', 0);
        $this->post('/pro/instances', ['status' => 'incoming'] + $batch)->assertSessionHasNoErrors();
        $unit = DeviceInstance::firstOrFail();
        $path = '/pro/instances/'.$unit->id;
        $update = ['revision' => 1, 'status' => 'stored', 'occurred_on' => '2025-01-04'];
        $this->put($path, $update)->assertSessionHasErrors('warehouse_id');
        $this->put($path, ['warehouse_id' => 99999] + $update)->assertSessionHasErrors('warehouse_id');
        $this->put($path, ['warehouse_id' => $warehouse->id] + $update)->assertSessionHasNoErrors();
        $this->put($path, ['revision' => 2, 'warehouse_id' => null] + $update)->assertSessionHasErrors('warehouse_id');
        $this->assertSame($warehouse->id, $unit->refresh()->warehouse_id);
        $this->assertSame(2, $unit->events()->count());

        $this->post('/pro/hubs', ['title' => 'Хаб'])->assertSessionHasErrors('warehouse_id');
        $this->post('/pro/hubs', ['title' => 'Хаб', 'warehouse_id' => $warehouse->id])->assertSessionHasNoErrors();
        $hub = Hub::sole();
        $this->put('/pro/hubs/'.$hub->id, ['title' => 'Хаб', 'warehouse_id' => null])->assertSessionHasErrors('warehouse_id');
        $this->assertSame($warehouse->id, $hub->refresh()->warehouse_id);
    }

    public function test_address_requires_a_real_building_but_not_a_unit(): void
    {
        $url = '/pro/warehouses';
        $fields = $this->loadAddress($this->fields['address']) + $this->fields;
        $this->post($url, $this->fields)->assertSessionHasErrors('address_key');
        $this->post($url, ['address_key' => 'absent'] + $fields)->assertSessionHasErrors('address_key');
        $this->post($url, ['address_version' => 'absent'] + $fields)->assertSessionHasErrors('address_key');
        $this->post($url, ['unit_number' => '12'] + $fields)->assertSessionHasErrors('unit_type');
        $this->assertDatabaseCount('warehouses', 0);
        $this->post($url, ['address' => 'Подмена адреса'] + $fields)->assertSessionHasNoErrors();
        $warehouse = Warehouse::sole();
        $this->assertSame($this->fields['address'], $warehouse->address);
        $this->assertSame('gar-1', $warehouse->address_details['gar_id']);
        $this->assertArrayNotHasKey('unit_number', $warehouse->address_details);

        foreach (['office' => 'офис', 'apartment' => 'кв.'] as $type => $label) {
            $this->put($url.'/'.$warehouse->id, [
                'unit_type' => $type, 'unit_number' => '12А', 'entrance' => '2', 'floor' => '0',
                'intercom' => 'Тестовый домофон', 'address_note' => 'Вход со двора',
            ] + $fields)->assertSessionHasNoErrors();
            $this->assertSame($fields['address'].', '.$label.' 12А', $warehouse->refresh()->address);
            $this->assertSame('0', $warehouse->address_details['floor']);
            $this->get($url.'/'.$warehouse->id)->assertOk()->assertSee('Вход со двора')->assertSee('12А');
            $this->get('/pro/map')->assertDontSee('Тестовый домофон')->assertDontSee('Вход со двора');
        }
        $this->put($url.'/'.$warehouse->id, $this->fields)->assertSessionHasErrors('address_key');
    }

    public function test_warehouse_address_map_and_permissions(): void
    {
        $url = '/pro/warehouses';
        $this->fields += $this->loadAddress($this->fields['address']);
        $this->get('/pro')->assertOk()->assertSee('data-key="warehouses"', false);
        $this->get($url.'/create')->assertOk()->assertDontSee('data-pro-map')->assertDontSee('data-show-warehouse')
            ->assertSee('data-place-warehouse')->assertSee('data-address-editor')->assertSee('Дополнительно');
        $this->post($url, ['title' => 'Склад'])->assertSessionHasErrors(['address_key', 'latitude', 'longitude']);
        $this->post($url, ['latitude' => 100, 'longitude' => -181] + $this->fields)
            ->assertSessionHasErrors(['latitude', 'longitude']);
        $this->post($url, $this->fields)->assertSessionHasNoErrors();
        $warehouse = Warehouse::sole();
        $this->post($url, $this->fields)->assertSessionHasErrors('title');
        $pin = 'data-show-warehouse="'.$warehouse->id.'"';
        $this->get($url)->assertOk()->assertSee($this->fields['address'])->assertSee($pin, false)
            ->assertSee('data-lucide="map-pin"', false)
            ->assertSee('data-pin-type="warehouse">'.$warehouse->id.'</td>', false);
        $this->get($url.'/'.$warehouse->id)->assertOk()->assertSee('57.610001')->assertSee('Устройства (0)')
            ->assertSee($pin, false)->assertSee('Показать на карте')->assertDontSee('data-pro-map')
            ->assertSeeInOrder(['name="longitude"', 'data-place-warehouse', 'Сохранить'], false);
        $this->put($url.'/'.$warehouse->id, ['title' => 'Новый склад'] + $this->fields)->assertSessionHasNoErrors();
        $this->get('/pro/map', ['X-Pro-Panel' => '1'])->assertOk()
            ->assertSee('data-warehouse-layer checked', false)->assertSee('data-warehouse-pins', false)
            ->assertSee('data-open-panel="warehouse"', false)->assertSee(route('pro.warehouses.show', $warehouse))
            ->assertSee('data-warehouse-id="'.$warehouse->id.'"', false)
            ->assertSee('data-pin-type="warehouse"', false)->assertSee($warehouse->address.'">'.$warehouse->id.'</a>', false)
            ->assertSee('Новый склад')->assertSee('39.880002')->assertSee($this->fields['address']);
        $this->actingAs(User::factory()->create(['status' => 'active']));
        $this->get('/pro/map')->assertOk()->assertDontSee('data-warehouse-layer', false)
            ->assertDontSee('data-warehouse-pins', false)->assertDontSee($this->fields['address']);
        $this->get($url)->assertForbidden();
        $this->get($url.'/'.$warehouse->id)->assertForbidden();
        $this->post($url, $this->fields)->assertForbidden();
        $this->put($url.'/'.$warehouse->id, $this->fields)->assertForbidden();
    }

    public function test_stock_and_hub_move_together_and_only_local_parts_can_be_installed(): void
    {
        $this->seed(HubPartSeeder::class);
        $a = Warehouse::create($this->fields);
        $b = Warehouse::create(['title' => 'Другой', 'address' => 'Иной адрес', 'longitude' => 40] + $this->fields);
        $model = HubModel::create(['title' => 'LH']);
        $board = CatalogCategory::where('hub_part_key', 'board')->sole()->models()->create(['title' => 'Плата A']);
        $slot = $model->slots()->create(['device_model_id' => $board->id]);
        $lamp = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа']);
        $batch = ['warehouse_id' => $a->id, 'status' => 'stored', 'occurred_on' => '2025-01-03', 'quantity' => 1];
        foreach ([$board, $lamp] as $part) {
            $this->post('/pro/instances', ['batch_token' => (string) Str::uuid(), 'device_model_id' => $part->id] + $batch)->assertSessionHasNoErrors();
        }
        $local = $board->instances()->sole();
        $remote = $board->instances()->create(['warehouse_id' => $b->id, 'status' => 'stored']);
        $this->post('/pro/hubs', ['title' => 'Хаб склада', 'hub_model_id' => $model->id, 'warehouse_id' => $a->id])->assertSessionHasNoErrors();
        $hub = Hub::sole();
        $path = '/pro/hubs/'.$hub->id;
        $this->get($path)->assertOk()->assertSee(DeviceInstance::number($local->id))->assertDontSee(DeviceInstance::number($remote->id));
        $this->post($path.'/parts', ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $remote->id])
            ->assertSessionHasErrors('device_instance_id');
        $this->post($path.'/parts', ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $local->id])->assertSessionHasNoErrors();
        $this->get('/pro/warehouses/'.$a->id)->assertOk()->assertSee('Хабы (1)')->assertSee('Устройства (1)')
            ->assertSee('Комплектующие хабов (1)')->assertSee('В хабе')->assertSee('Лампа');
        $this->put('/pro/instances/'.$local->id, ['revision' => $local->refresh()->revision, 'status' => 'mounted', 'warehouse_id' => $b->id] + $batch)
            ->assertSessionHasErrors('warehouse_id');
        $this->put($path, ['title' => 'Хаб склада', 'warehouse_id' => $b->id])->assertSessionHasErrors('warehouse_id');
        $this->put($path, ['movement' => 'send', 'origin_id' => $a->id, 'destination_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertNull($local->refresh()->warehouse_id);
        $this->put($path, ['movement' => 'receive', 'destination_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $local->refresh()->warehouse_id);
        $this->assertSame([$b->id, null, $a->id, $a->id], $local->events()->pluck('warehouse_id')->all());
        $this->get('/pro/instances')->assertOk()->assertSee('data-warehouse-filter', false)->assertSee('Другой');
        $this->get('/pro/instances/'.$local->id)->assertOk()->assertSee('Другой')->assertSee('Основной');
        $this->delete($path.'/parts/'.$local->id, ['reason' => 'Замена'])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $local->refresh()->warehouse_id);
        $this->assertSame($a->id, $lamp->instances()->sole()->warehouse_id);
    }
}
