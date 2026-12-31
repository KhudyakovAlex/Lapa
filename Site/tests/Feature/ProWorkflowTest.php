<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\DeviceInstance;
use App\Models\Employee;
use App\Models\HubFirmwareVersion;
use App\Models\HubModel;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Database\Seeders\HubPartSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Employee $worker;

    private array $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $user = User::where('login', 'admin')->sole();
        $this->actingAs($user);
        $this->worker = Employee::create(['title' => 'Сотрудник', 'type' => 'courier', 'address_details' => [], 'user_id' => $user->id, 'address' => 'Дом', 'latitude' => 57, 'longitude' => 39]);
        $this->order = ['kind' => 'service', 'customer_path' => 'ready', 'works' => ['delivery'], 'employee_id' => $this->worker->id, 'status' => 'new', 'phone' => '+79990000102', 'address_label' => 'Дом', 'revision' => 1];
        $this->warehouse = Warehouse::create(['title' => 'Склад', 'address' => 'Дом', 'latitude' => 57, 'longitude' => 39]);
    }

    private function lamp(): DeviceInstance
    {
        $model = CatalogCategory::create(['title' => 'Освещение'])->models()->create(['title' => 'Лампа']);

        return $model->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
    }

    private function assembly(): array
    {
        $this->seed(HubPartSeeder::class);
        $model = HubModel::create(['title' => 'Хаб']);
        $board = CatalogCategory::where('hub_part_key', 'board')->sole()->models()->create(['title' => 'Плата']);
        $slot = $model->slots()->create(['device_model_id' => $board->id]);
        $part = $board->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $firmware = HubFirmwareVersion::create(['title' => '1.0']);
        $hub = $model->hubs()->create(['title' => 'Первый', 'warehouse_id' => $this->warehouse->id, 'firmware_version_id' => $firmware->id]);
        $this->post("/pro/hubs/$hub->id/parts", ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $part->id])->assertSessionHasNoErrors();
        $this->put("/pro/hubs/$hub->id", ['title' => 'Первый', 'status' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('mounted', $part->refresh()->status);
        $this->assertNotNull($hub->refresh()->inspection);
        $kit = $hub->kits()->create(['title' => 'Тест']);

        return [$hub, $part, $kit];
    }

    public function test_order_checks_work_access_visits_and_revision(): void
    {
        foreach (['electrical', 'setup'] as $work) {
            $this->post('/pro/orders', ['works' => [$work], 'required_type' => 'courier'] + $this->order)->assertSessionHasErrors('employee_id');
        }
        $this->post('/pro/orders', ['customer_path' => 'installation'] + $this->order)->assertSessionHasErrors('works');
        $this->post('/pro/orders', ['delivery_address' => 'Другой дом', 'visit_from' => '2027-01-01T10:00', 'visit_to' => '2027-01-01T11:00'] + $this->order)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertNull($order->delivery_address);
        $url = '/pro/orders/'.$order->id;
        $this->put($url, ['status' => 'completed'] + $this->order)->assertSessionHasErrors('reason');
        $this->put($url.'/status', ['revision' => 1, 'status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->put($url, $this->order)->assertSessionHasErrors('revision');
        $this->put($url.'/status', ['revision' => 2, 'status' => 'attempt', 'reason' => 'Клиента нет'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Клиента нет');
        $this->assertNull($order->refresh()->visit_from);
        $this->worker->update(['user_id' => User::factory()->create(['status' => 'active'])->id]);
        $this->post('/pro/orders', $this->order)->assertSessionHasErrors('employee_id');
    }

    public function test_kit_reservation_issue_and_return_keep_part_attached(): void
    {
        [$hub,$part,$kit] = $this->assembly();
        $lamp = $this->lamp();
        $this->post("/pro/kits/$kit->id/instances", ['device_instance_id' => $lamp->id])->assertSessionHasNoErrors();
        $data = ['kind' => 'kit', 'kit_id' => $kit->id] + $this->order;
        $this->post('/pro/orders', $data)->assertSessionHasNoErrors();
        $this->post('/pro/orders', $data)->assertSessionHasErrors('kit_id');
        $order = Order::sole();
        $url = "/pro/orders/$order->id";
        $this->put($url.'/status', ['revision' => 1, 'status' => 'in_progress'])->assertSessionHasNoErrors();
        $finish = ['revision' => 2, 'status' => 'completed'];
        $this->put($url.'/status', $finish)->assertSessionHasErrors('kit_id');
        $issue = $part->issues()->create(['stage' => 'stored', 'kind' => 'Тест', 'description' => 'Не работает', 'detected_on' => '2025-01-01', 'status' => 'open', 'blocking' => true]);
        $this->put($url.'/status', $finish + ['handover' => 1])->assertSessionHasErrors('status');
        $issue->update(['status' => 'resolved', 'solution' => 'Исправлено']);
        $this->put($url.'/status', $finish + ['handover' => 1])->assertSessionHasNoErrors();
        $this->assertNull($part->refresh()->warehouse_id);
        $this->assertSame('active', $lamp->refresh()->status);
        $this->get($url)->assertOk()->assertSee(DeviceInstance::number($lamp->id));
        $this->put($url, $data)->assertSessionHasErrors('revision');
        $this->assertSame('completed', $order->refresh()->status);
        $this->post($url.'/receive', ['warehouse_id' => $this->warehouse->id, 'revision' => 3])->assertSessionHasNoErrors();
        $this->assertSame($hub->id, $part->hubs()->sole()->id);
        $this->assertSame($this->warehouse->id, $part->refresh()->warehouse_id);
        $this->assertSame('returned', $lamp->refresh()->status);
        $this->assertNull($order->refresh()->reserved_hub_id);
        $this->get("/pro/hubs/$hub->id")->assertOk()->assertSee('Проверка готовности');
        $this->get("/pro/kits/$kit->id")->assertOk()->assertSee('Возврат комплекта');
    }

    public function test_unavailable_assets_firmware_and_cancellation(): void
    {
        [$hub,$part,$kit] = $this->assembly();
        $this->post('/pro/orders', ['kind' => 'kit', 'kit_id' => $kit->id] + $this->order)->assertSessionHasNoErrors();
        $this->put('/pro/orders/'.Order::sole()->id, ['kind' => 'kit', 'kit_id' => $kit->id, 'status' => 'cancelled', 'reason' => 'Отказ'] + $this->order)->assertSessionHasNoErrors();
        $this->assertNull(Order::sole()->reserved_hub_id);
        $version = HubFirmwareVersion::create(['title' => '2.0']);
        $this->put("/pro/hubs/$hub->id", ['title' => 'Первый', 'status' => 'ready', 'firmware_version_id' => $version->id])->assertSessionHasNoErrors();
        $this->assertNull($hub->refresh()->inspection);
        $this->assertSame('assembly', $hub->status);
        $unit = $this->lamp();
        foreach (['retired', 'cancelled', 'supplier_return', 'incoming', 'active'] as $stage) {
            $unit->update(['status' => $stage]);
            $this->post("/pro/kits/$kit->id/instances", ['device_instance_id' => $unit->id])->assertSessionHasErrors('device_instance_id');
        }
        $this->put("/pro/hubs/$hub->id", ['title' => 'Первый', 'status' => 'retired'])->assertSessionHasNoErrors();
        $this->post('/pro/kits', ['title' => 'Другой', 'hub_id' => $hub->id])->assertSessionHasErrors('hub_id');
    }

    public function test_manual_operation_retirement_and_returns(): void
    {
        $lamp = $this->lamp();
        $batch = ['batch_token' => (string) Str::uuid(), 'quantity' => 3, 'device_model_id' => $lamp->device_model_id, 'status' => 'retired', 'occurred_on' => '2025-01-02'];
        foreach ([1, 2] as $i) {
            $this->post('/pro/instances', $batch)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('device_instances', 4);
        $unit = DeviceInstance::latest('id')->first();
        $url = '/pro/instances/'.$unit->id;
        $this->put($url, ['revision' => 1, 'status' => 'shipped'] + $batch)->assertSessionHasErrors('status');
        $this->put($url, ['revision' => 1, 'restore' => 1, 'warehouse_id' => $this->warehouse->id, 'reason' => 'Ошибочный номер'])->assertSessionHasNoErrors();
        $data = ['occurred_on' => now('Europe/Moscow')->toDateString()];
        $this->put($url, ['revision' => 2, 'status' => 'shipped'] + $data)->assertSessionHasNoErrors();
        $this->put($url, ['revision' => 3, 'status' => 'supplier_return'] + $data)->assertSessionHasErrors('status');
        $this->put($url, ['revision' => 3, 'status' => 'returned'] + $data)->assertSessionHasNoErrors();
        $this->put($url, ['revision' => 4, 'status' => 'supplier_return'] + $data)->assertSessionHasNoErrors();
    }

    public function test_interwarehouse_acceptance_and_manual_cost_journal(): void
    {
        $lamp = $this->lamp();
        $url = '/pro/instances/'.$lamp->id;
        $b = Warehouse::create(['title' => 'Второй', 'address' => 'Дом', 'latitude' => 57, 'longitude' => 39]);
        $move = ['origin_id' => $this->warehouse->id, 'destination_id' => $b->id];
        $this->put($url, ['movement' => 'send'] + $move)->assertSessionHasNoErrors();
        $this->assertNull($lamp->refresh()->warehouse_id);
        $this->get($url)->assertOk()->assertSee('Подтвердить приёмку');
        $this->put($url, ['movement' => 'receive'] + $move)->assertSessionHasNoErrors();
        $this->assertSame($b->id, $lamp->refresh()->warehouse_id);
        $edit = ['status' => 'stored', 'unit_cost' => '200.40', 'revision' => $lamp->revision, 'occurred_on' => now('Europe/Moscow')->toDateString()];
        $this->put($url, $edit)->assertSessionHasErrors('reason');
        $this->put($url, ['reason' => 'Сверка с чеком'] + $edit)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Сверка с чеком');
    }
}
