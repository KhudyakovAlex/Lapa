<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\CatalogCategory;
use App\Models\DeviceInstance;
use App\Models\DeviceModel;
use App\Models\Hub;
use App\Models\HubFirmwareVersion;
use App\Models\HubModel;
use App\Models\Kit;
use App\Models\Resource;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Database\Seeders\HubPartSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HubKitTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $this->warehouse = Warehouse::create(['title' => 'Основной', 'address' => 'Тест, д. 1', 'latitude' => 57, 'longitude' => 40]);
    }

    public function test_a_physical_instance_can_only_belong_to_one_kit(): void
    {
        $this->get('/pro')->assertOk()->assertSee('data-key="hubs"', false)->assertSee('data-key="kits"', false);
        $this->post('/pro/hubs', ['warehouse_id' => $this->warehouse->id, 'title' => 'Хаб склада', 'serial' => 'LAPA-H-1'])->assertSessionHasNoErrors();
        $hub = Hub::firstOrFail();
        $this->get('/pro/hubs', ['X-Pro-Panel' => '1'])->assertOk()->assertSee('data-open-panel="hub"', false);
        $this->post('/pro/kits', ['title' => 'Стартовый'])->assertSessionHasErrors('hub_id');
        $this->post('/pro/kits', ['title' => 'Стартовый', 'hub_id' => $hub->id])->assertSessionHasNoErrors();
        $kit = Kit::firstOrFail();
        $other = $hub->kits()->create(['title' => 'Дополнительный']);
        $this->put(route('pro.kits.update', $kit), ['title' => 'Комплект для прихожей', 'hub_id' => $hub->id])
            ->assertRedirect(route('pro.kits.show', $kit));
        $this->get('/pro/kits', ['X-Pro-Panel' => '1'])->assertOk()->assertSee('data-open-panel="kit"', false)
            ->assertSee('Комплект для прихожей')->assertSee($hub->title);

        $model = CatalogCategory::create(['title' => 'Освещение'])->models()->create(['title' => 'Лампа']);
        $instance = new DeviceInstance(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $instance->model()->associate($model)->save();
        $data = ['device_instance_id' => $instance->id];

        $this->post(route('pro.kits.instances.store', $kit), $data)->assertSessionHasNoErrors();
        $this->post(route('pro.kits.instances.store', $kit), $data)->assertSessionHasNoErrors();
        $this->from(route('pro.kits.show', $other))->post(route('pro.kits.instances.store', $other), $data)
            ->assertSessionHasErrors('device_instance_id');
        $this->assertDatabaseCount('kit_device_instances', 1);
        $this->assertDatabaseHas('kit_device_instances', ['kit_id' => $kit->id] + $data);
        $this->get(route('pro.kits.show', $kit), ['X-Pro-Panel' => '1'])->assertOk()
            ->assertSee(DeviceInstance::number($instance->id))->assertSee('Лампа');

        $this->delete(route('pro.kits.instances.destroy', [$kit, $instance]), ['reason' => 'Замена'])->assertRedirect(route('pro.kits.show', $kit));
        $this->assertDatabaseCount('kit_device_instances', 0);
        $this->assertModelExists($instance);
        $this->post(route('pro.kits.instances.store', $other), $data)->assertSessionHasNoErrors();
    }

    public function test_parts_use_catalog_models_and_only_received_units_can_be_installed_once(): void
    {
        $this->seed(HubPartSeeder::class);
        $this->seed(HubPartSeeder::class);
        $root = CatalogCategory::where('hub_part_key', 'root')->sole();
        $this->assertCount(5, $root->children);
        $card = ['title' => 'Orange Pi Zero 3', 'protocol' => 'none'];
        $this->post(route('pro.catalog.models.store'), $card + ['category_id' => $root->id])->assertSessionHasErrors('category_id');
        $this->post(route('pro.catalog.models.store'), $card + ['category_id' => $root->children->firstWhere('hub_part_key', 'board')->id])
            ->assertSessionHasNoErrors();
        $model = DeviceModel::sole();
        $this->get(route('pro.catalog.models.index', ['category' => $root->id]))->assertOk()->assertSee($card['title']);
        $part = $model->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $incoming = $model->instances()->create(['status' => 'incoming']);
        $lamp = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа'])->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $configuration = HubModel::create(['title' => 'LH-01']);
        $slot = $configuration->slots()->create(['device_model_id' => $model->id]);
        $hub = Hub::create(['warehouse_id' => $this->warehouse->id, 'title' => 'Сборка 1', 'hub_model_id' => $configuration->id]);
        $other = Hub::create(['warehouse_id' => $this->warehouse->id, 'title' => 'Сборка 2', 'hub_model_id' => $configuration->id]);
        $kit = $hub->kits()->create(['title' => 'Тест']);
        $data = ['device_instance_id' => $part->id, 'hub_model_slot_id' => $slot->id];
        foreach ([$lamp, $incoming] as $wrong) {
            $this->post(route('pro.hubs.parts.store', $hub), ['device_instance_id' => $wrong->id] + $data)->assertSessionHasErrors('device_instance_id');
        }
        $this->post(route('pro.kits.instances.store', $kit), $data)->assertSessionHasErrors('device_instance_id');
        $this->post(route('pro.hubs.parts.store', $hub), $data)->assertSessionHasNoErrors();
        $this->get(route('pro.hubs.show', $hub))->assertOk()->assertSee(DeviceInstance::number($part->id))->assertDontSee('Лампа');
        $this->get(route('pro.instances.show', $part))->assertOk()->assertSee('Сборка 1');
        $this->get(route('pro.instances.index'))->assertOk()->assertSee('data-purpose="part"', false)->assertSee('В хабе');
        $this->get(route('pro.catalog.models.index', ['category' => $root->id]))->assertOk()
            ->assertSee('Свободно 0 · В хабах 1 · Ожидается 1');
        $this->put(route('pro.catalog.models.update', $model), $card + ['category_id' => $lamp->model->category_id])
            ->assertSessionHasErrors('category_id');
        $this->post(route('pro.catalog.categories.store'), ['title' => 'Другие', 'parent_id' => $root->id])
            ->assertSessionHasErrors('parent_id');
        $this->post(route('pro.hubs.parts.store', $other), $data)->assertSessionHasErrors('device_instance_id');
        $this->delete(route('pro.hubs.parts.destroy', [$hub, $part]), ['reason' => 'Замена'])->assertRedirect();
        $this->post(route('pro.hubs.parts.store', $other), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hub_device_instances', $data + ['hub_id' => $other->id]);
    }

    public function test_hubs_use_models_and_editable_firmware_versions(): void
    {
        $this->seed(HubPartSeeder::class);
        $hardware = '/pro/hub-models';
        $firmware = '/pro/directories/firmware-versions';
        $this->get('/pro/directories/hardware-versions')->assertRedirect($hardware);
        $this->get($hardware.'/create')->assertOk()->assertSee('Платы');
        $this->post($hardware, ['title' => 'Orange Pi Zero 3', 'parts' => []])->assertSessionHasNoErrors();
        $this->post($firmware, ['title' => '1.0.0-rc.1'])->assertRedirect($firmware)->assertSessionHasNoErrors();
        $this->get($hardware)->assertOk()->assertSee('Модели хабов')->assertSee('Orange Pi Zero 3');
        $this->get($firmware)->assertOk()->assertSee('Версии прошивки')->assertSee('1.0.0-rc.1');
        $this->post($firmware, ['title' => '1.0.0-rc.1'])->assertSessionHasErrors('title');

        $fields = [
            'title' => 'Хаб склада',
            'warehouse_id' => $this->warehouse->id,
            'hub_model_id' => HubModel::sole()->id,
            'firmware_version_id' => DB::table('hub_firmware_versions')->value('id'),
        ];
        $this->post('/pro/hubs', $fields)->assertSessionHasNoErrors();
        $hub = Hub::firstOrFail();
        $this->assertDatabaseHas('hubs', $fields);
        $this->get(route('pro.hubs.show', $hub))->assertOk()->assertSee('Orange Pi Zero 3')->assertSee('1.0.0-rc.1');

        $this->put($firmware.'/'.$fields['firmware_version_id'], ['title' => '1.0.0'])
            ->assertRedirect($firmware)->assertSessionHasNoErrors();
        $this->get('/pro/hubs', ['X-Pro-Panel' => '1'])->assertSee('1.0.0')->assertDontSee('1.0.0-rc.1');

        $this->put(route('pro.hubs.update', $hub), ['firmware_version_id' => 99999] + $fields)
            ->assertSessionHasErrors('firmware_version_id');
        $this->assertDatabaseHas('hubs', $fields);
        $this->put(route('pro.hubs.update', $hub), ['firmware_version_id' => null] + $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hubs', ['firmware_version_id' => null] + $fields);
    }

    public function test_migration_preserves_existing_hardware_versions(): void
    {
        $models = require database_path('migrations/2026_12_31_000015_create_hub_models.php');
        $models->down();
        $migration = require database_path('migrations/2026_12_31_000013_create_hub_version_directories.php');
        $migration->down();
        DB::table('hubs')->insert([
            ['title' => 'Первый', 'hardware_version' => 'Orange Pi Zero 3'],
            ['title' => 'Второй', 'hardware_version' => 'Orange Pi Zero 3'],
            ['title' => 'Третий', 'hardware_version' => null],
        ]);
        $migration->up();

        $this->assertDatabaseCount('hub_hardware_versions', 1);
        $this->assertDatabaseCount('hub_firmware_versions', 0);
        $id = DB::table('hub_hardware_versions')->value('id');
        $models->up();
        $this->assertSame($id, HubModel::sole()->id);
        $this->assertSame('Orange Pi Zero 3', Hub::where('title', 'Первый')->firstOrFail()->hubModel->title);
        $this->assertSame('Orange Pi Zero 3', Hub::where('title', 'Второй')->firstOrFail()->hubModel->title);
        $this->assertDatabaseHas('hubs', ['title' => 'Третий', 'hub_model_id' => null, 'firmware_version_id' => null]);
    }

    public function test_configuration_limits_each_slot_to_one_matching_available_unit(): void
    {
        $this->seed(HubPartSeeder::class);
        $boards = CatalogCategory::where('hub_part_key', 'board')->sole();
        $board = $boards->models()->create(['title' => 'Плата A']);
        $other = $boards->models()->create(['title' => 'Плата Б']);
        $case = CatalogCategory::where('hub_part_key', 'case')->sole()->models()->create(['title' => 'Корпус']);
        $lamp = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа']);
        $url = '/pro/hub-models';
        $fields = ['title' => 'LH-01', 'notes' => 'Основная', 'parts' => [
            $boards->id => [$board->id, $board->id], $case->category_id => [$case->id],
        ]];
        $this->get('/pro')->assertSee('data-key="hub-models"', false)->assertDontSee('Аппаратные версии');
        foreach ([$case, $lamp] as $wrong) {
            $this->post($url, ['parts' => [$boards->id => [$wrong->id]]] + $fields)->assertSessionHasErrors('parts');
        }
        $this->post($url, ['parts' => [$lamp->category_id => [$lamp->id]]] + $fields)->assertSessionHasErrors('parts');
        $this->post($url, $fields)->assertSessionHasNoErrors();
        $model = HubModel::sole();
        $this->post($url, $fields)->assertSessionHasErrors('title');
        $this->get($url.'/'.$model->id)->assertOk()->assertSee('Основная')->assertSee('Плата A')->assertDontSee('Лампа');
        $this->assertCount(3, $model->slots);
        $this->assertFalse($case->deleteFromCatalog());
        $this->put(route('pro.catalog.models.update', $case), ['title' => 'Корпус', 'protocol' => 'none', 'category_id' => $boards->id])
            ->assertSessionHasErrors('category_id');
        $unit = $board->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $extra = $board->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $wrong = $other->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $hub = Hub::create(['warehouse_id' => $this->warehouse->id, 'title' => 'Первый']);
        $path = route('pro.hubs.show', $hub);
        $slot = $model->slots->where('device_model_id', $board->id)->last();
        $input = ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $unit->id];
        $this->post($path.'/parts', $input)->assertSessionHasErrors('hub_model_slot_id');
        $this->put($path, ['title' => 'Первый', 'hub_model_id' => $model->id])->assertSessionHasNoErrors();
        $this->get($path)->assertOk()->assertSee('Установлено 0 из 3')->assertSee('Нет свободных экземпляров')
            ->assertSee(DeviceInstance::number($unit->id))->assertDontSee(DeviceInstance::number($wrong->id));
        $this->post($path.'/parts', ['device_instance_id' => $wrong->id] + $input)->assertSessionHasErrors('device_instance_id');
        $this->post($path.'/parts', $input)->assertSessionHasNoErrors();
        $this->post($path.'/parts', ['device_instance_id' => $extra->id] + $input)->assertSessionHasErrors('hub_model_slot_id');
        $this->get($path)->assertOk()->assertSee('Установлено 1 из 3')->assertSee('Снять');
        $this->put($path, ['title' => 'Первый', 'hub_model_id' => null])->assertSessionHasErrors('hub_model_id');
        $this->put($url.'/'.$model->id, ['parts' => [$boards->id => [$other->id]]] + $fields)->assertSessionHasErrors('parts');
        $this->assertDatabaseCount('hub_model_slots', 3);
        $this->put($url.'/'.$model->id, ['parts' => [$boards->id => [$board->id]]] + $fields)->assertSessionHasNoErrors();
        $this->assertSame($slot->id, $model->slots()->sole()->id);
        $this->get($path)->assertOk()->assertSee('Установлено 1 из 1');
        $this->delete($path.'/parts/'.$unit->id, ['reason' => 'Замена'])->assertSessionHasNoErrors();
        $this->put($path, ['title' => 'Первый', 'hub_model_id' => null])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('device_instances', ['id' => $unit->id, 'status' => 'stored']);
    }

    public function test_one_of_several_allowed_parts_fills_one_position_and_remains_protected(): void
    {
        $this->seed(HubPartSeeder::class);
        $cases = CatalogCategory::where('hub_part_key', 'case')->sole();
        $white = $cases->models()->create(['title' => 'Белый']);
        $black = $cases->models()->create(['title' => 'Чёрный']);
        $third = $cases->models()->create(['title' => 'Другой']);
        $board = CatalogCategory::where('hub_part_key', 'board')->sole()->models()->create(['title' => 'Плата']);
        $fields = ['title' => 'Прототип', 'parts' => [$cases->id => [$white->id]]];
        $options = fn ($ids) => ['alternatives' => [$cases->id => [$ids]]] + $fields;
        $this->post('/pro/hub-models', $options([$board->id]))->assertSessionHasErrors('parts');
        $this->post('/pro/hub-models', $options([$black->id, $white->id, $black->id]))->assertSessionHasNoErrors();
        $model = HubModel::sole();
        $slot = $model->slots()->sole();
        $this->assertSame([$white->id, $black->id], $slot->allowedIds());
        $this->get('/pro/hub-models/'.$model->id)->assertOk()->assertSee('Допустимые замены (1)');
        $this->assertFalse($black->deleteFromCatalog());
        $this->put(route('pro.catalog.models.update', $black), [
            'title' => 'Чёрный', 'protocol' => 'none', 'category_id' => $board->category_id,
        ])->assertSessionHasErrors('category_id');
        $stock = ['status' => 'stored', 'warehouse_id' => $this->warehouse->id];
        $part = $black->instances()->create($stock);
        $wrong = $third->instances()->create($stock);
        $hub = Hub::create(['title' => 'Первый', 'hub_model_id' => $model->id, 'warehouse_id' => $this->warehouse->id]);
        $path = route('pro.hubs.show', $hub);
        $this->get($path)->assertOk()->assertSee(DeviceInstance::number($part->id))->assertDontSee(DeviceInstance::number($wrong->id));
        $input = ['hub_model_slot_id' => $slot->id];
        $this->post($path.'/parts', $input + ['device_instance_id' => $wrong->id])->assertSessionHasErrors('device_instance_id');
        $this->post($path.'/parts', $input + ['device_instance_id' => $part->id])->assertSessionHasNoErrors();
        $this->get($path)->assertOk()->assertSee('Установлено 1 из 1')->assertSee('Чёрный');
        $this->put('/pro/hub-models/'.$model->id, $fields)->assertSessionHasErrors('parts');
        $this->put($path, ['title' => $hub->title, 'status' => 'ready',
            'firmware_version_id' => HubFirmwareVersion::create(['title' => '0.1'])->id])->assertSessionHasNoErrors();
        $this->assertSame('ready', $hub->refresh()->status);
    }

    public function test_readiness_requires_a_complete_configuration_firmware_and_manual_confirmation(): void
    {
        $this->seed(HubPartSeeder::class);
        $board = CatalogCategory::where('hub_part_key', 'board')->sole()->models()->create(['title' => 'Плата']);
        $model = HubModel::create(['title' => 'LH']);
        $firmware = HubFirmwareVersion::create(['title' => '1.0']);
        $warehouse = $this->warehouse;
        $fields = ['title' => 'Хаб', 'hub_model_id' => $model->id, 'warehouse_id' => $warehouse->id];
        $this->post('/pro/hubs', ['status' => 'ready'] + $fields)->assertSessionHasErrors('status');
        $this->post('/pro/hubs', $fields)->assertSessionHasNoErrors();
        $hub = Hub::sole();
        $kit = $hub->kits()->create(['title' => 'Стартовый']);
        $path = '/pro/hubs/'.$hub->id;
        $transition = fn ($state, $extra = []) => $this->put($path, ['title' => 'Хаб', 'status' => $state] + $extra);
        $this->get($path, ['X-Pro-Panel' => '1'])->assertOk()->assertSee('В сборке')->assertDontSee('В эксплуатации');
        $transition('ready')->assertSessionHasErrors('status');
        $slot = $model->slots()->create(['device_model_id' => $board->id]);
        $part = $board->instances()->create(['status' => 'stored', 'warehouse_id' => $warehouse->id]);
        $input = ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $part->id];
        $version = ['firmware_version_id' => $firmware->id];
        $transition('ready', $version)->assertSessionHasErrors('status');
        $this->post($path.'/parts', $input)->assertSessionHasNoErrors();
        $transition('ready')->assertSessionHasErrors('firmware_version_id');
        $transition('active', $version)->assertSessionHasErrors('status');
        $transition('assembly', $version)->assertSessionHasNoErrors();
        $this->assertSame('assembly', $hub->refresh()->status);
        $transition('ready')->assertSessionHasNoErrors();
        $this->assertSame('ready', $hub->refresh()->status);
        $transition('ready', ['firmware_version_id' => null])->assertSessionHasErrors('firmware_version_id');
        $transition('ready', ['warehouse_id' => null])->assertSessionHasErrors('warehouse_id');
        $this->put('/pro/hub-models/'.$model->id, [
            'title' => 'LH', 'parts' => [$board->category_id => [$board->id, $board->id]],
        ])->assertSessionHasErrors('parts');
        $this->assertSame(1, $model->slots()->count());
        $this->delete($path.'/parts/'.$part->id, ['reason' => 'Замена'])->assertSessionHasNoErrors();
        $this->assertSame('assembly', $hub->refresh()->status);
        $this->post($path.'/parts', $input)->assertSessionHasNoErrors();
        $transition('ready')->assertSessionHasNoErrors();
        $transition('active')->assertSessionHasNoErrors();
        $this->get('/pro/hubs', ['X-Pro-Panel' => '1'])->assertOk()->assertSee('Состояние')->assertSee('В эксплуатации');
        $this->delete($path.'/parts/'.$part->id, ['reason' => 'Замена'])->assertSessionHasNoErrors();
        $this->assertSame('assembly', $hub->refresh()->status);
        $this->assertSame($hub->id, $kit->refresh()->hub_id);
        $this->assertSame($warehouse->id, $hub->warehouse_id);
        $this->assertSame($firmware->id, $hub->firmware_version_id);
    }

    public function test_retired_hub_can_be_dismantled_but_cannot_be_rebuilt_or_reactivated(): void
    {
        $this->seed(HubPartSeeder::class);
        $board = CatalogCategory::where('hub_part_key', 'board')->sole()->models()->create(['title' => 'Плата']);
        $model = HubModel::create(['title' => 'LH']);
        $slot = $model->slots()->create(['device_model_id' => $board->id]);
        $part = $board->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id]);
        $hub = $model->hubs()->create(['warehouse_id' => $this->warehouse->id, 'title' => 'Хаб']);
        $path = '/pro/hubs/'.$hub->id;
        $input = ['hub_model_slot_id' => $slot->id, 'device_instance_id' => $part->id];
        $this->post($path.'/parts', $input)->assertSessionHasNoErrors();
        $this->put($path, ['title' => 'Хаб', 'status' => 'retired'])->assertSessionHasNoErrors();
        $this->delete($path.'/parts/'.$part->id, ['reason' => 'Замена'])->assertSessionHasNoErrors();
        $this->assertSame('retired', $hub->refresh()->status);
        $this->assertFalse($hub->parts()->exists());
        $this->get($path, ['X-Pro-Panel' => '1'])->assertOk()->assertSee('Списан')
            ->assertDontSee('data-hub-status')->assertDontSee('Установить');
        $this->post($path.'/parts', $input)->assertSessionHasErrors('status');
        $this->put($path, ['title' => 'Хаб', 'status' => 'assembly'])->assertSessionHasErrors('status');
        $this->assertSame('retired', $hub->refresh()->status);
    }

    public function test_kit_viewer_cannot_edit_or_open_the_hub(): void
    {
        $hub = Hub::create(['warehouse_id' => $this->warehouse->id, 'title' => 'Хаб склада']);
        $kit = $hub->kits()->create(['title' => 'Стартовый']);
        $role = Role::create(['title' => 'Читатель комплектов']);
        $this->put(route('pro.roles.update', $role), [
            'title' => $role->title,
            'permissions' => [Action::whereHas('type', fn ($query) => $query->where('name', 'kits'))
                ->where('name', 'read')->firstOrFail()->id],
            'panels' => [Resource::where('object_key', 'kits')->firstOrFail()->id],
        ])->assertSessionHasNoErrors();
        $viewer = User::factory()->create(['status' => 'active']);
        $viewer->roles()->attach($role);

        $this->actingAs($viewer)->get('/pro')->assertOk()->assertSee('data-key="kits"', false)
            ->assertDontSee('data-key="hubs"', false);
        $this->get(route('pro.kits.show', $kit))->assertOk()->assertSee($hub->title)
            ->assertDontSee('data-open-panel="hub"', false);
        $this->get(route('pro.hubs.show', $hub))->assertForbidden();
        $this->get('/pro/hub-models')->assertForbidden();
        $this->post('/pro/hub-models')->assertForbidden();
        $this->get(route('pro.kits.create'))->assertForbidden();
        $this->put(route('pro.kits.update', $kit))->assertForbidden();
        $this->post(route('pro.kits.instances.store', $kit))->assertForbidden();
    }
}
