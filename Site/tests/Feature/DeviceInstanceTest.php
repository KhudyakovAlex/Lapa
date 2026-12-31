<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\CatalogCategory;
use App\Models\DeviceInstance;
use App\Models\DeviceIssue;
use App\Models\DeviceModel;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OfferWriter;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceInstanceTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private DeviceModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->firstOrFail());
        $this->warehouse = Warehouse::create(['title' => 'Основной', 'address' => 'Тест, д. 1', 'latitude' => 57, 'longitude' => 40]);
        $this->model = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа', 'protocol' => 'zigbee']);
    }

    private function batch(): array
    {
        return ['batch_token' => (string) Str::uuid(), 'quantity' => 3, 'device_model_id' => $this->model->id, 'status' => 'ordered',
            'occurred_on' => '2025-01-01', 'unit_cost' => '121,55', 'purchase_order' => 'ABC-123'];
    }

    public function test_batch_events_and_model_protection(): void
    {
        $this->assertNull($this->model->archived_at);
        $this->get('/pro/instances/create')->assertOk()->assertSee('Лампа · Zigbee');
        $this->post('/pro/instances', $this->batch() + ['serial' => 'shared'])->assertSessionHasErrors('serial');
        $this->post('/pro/instances', $this->batch())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('device_instances', 3);
        $this->assertDatabaseCount('device_instance_events', 3);
        $this->assertNotNull($this->model->refresh()->archived_at);
        $item = DeviceInstance::firstOrFail();
        $path = '/pro/instances/'.$item->id;
        $this->get('/pro/instances')->assertOk()->assertSee(DeviceInstance::number($item->id))->assertSee('ABC-123')
            ->assertSee('data-print-list="1" disabled', false)->assertSee('data-print-list="2" disabled', false);
        $this->get($path)->assertOk()->assertSee('Модель и предложения')->assertSee('data-qr=', false);
        $data = ['revision' => 1, 'status' => 'stored', 'warehouse_id' => $this->warehouse->id, 'occurred_on' => '2025-01-03', 'location' => 'Склад',
            'ieee' => '00:11:22:33:44:55:66:aa', 'unit_cost' => '121.55'];
        $this->put($path, $data)->assertSessionHasNoErrors();
        $this->assertSame('00112233445566AA', $item->refresh()->ieee);
        $this->assertSame(2, $item->events()->count());
        $this->put($path, $data)->assertSessionHasErrors('revision');
        $this->put($path, ['revision' => 2, 'status' => 'setup', 'occurred_on' => '2025-01-02'] + $data)
            ->assertSessionHasErrors('occurred_on');
        $offer = OfferWriter::append($this->model, ['url' => 'https://example.org/1']);
        $this->assertNull($this->model->refresh()->archived_at);
        OfferWriter::remove($offer);
        $this->assertNotNull($this->model->refresh()->archived_at);
        $this->assertFalse($this->model->deleteFromCatalog());
        $this->assertDatabaseCount('device_instances', 3);
        $this->assertDatabaseHas('device_instances', ['id' => $item->id, 'unit_cost' => 121.55]);
    }

    public function test_instance_names_link_to_their_own_active_or_archived_model_panel(): void
    {
        $other = $this->model->replicate();
        $other->title = 'Бра';
        $other->save();
        OfferWriter::append($other, ['url' => 'https://example.org/light']);
        $this->post('/pro/instances', ['quantity' => 1] + $this->batch())->assertSessionHasNoErrors();
        $this->post('/pro/instances', ['quantity' => 1, 'device_model_id' => $other->id] + $this->batch())
            ->assertSessionHasNoErrors();

        $list = $this->get('/pro/instances')->assertOk();
        foreach ([$this->model->refresh(), $other] as $model) {
            $url = route('pro.catalog.models.index', ['model' => $model->id]);
            $list->assertSee('<a data-open-panel="model" href="'.$url.'">'.$model->displayTitle().'</a>', false);
            $this->get($url, ['X-Pro-Panel' => 'model'])->assertOk()
                ->assertSee('Модель «'.$model->title.'»')->assertDontSee('models-layout');
        }
    }

    public function test_list_and_card_show_first_receipt_per_unit_after_moves_and_return(): void
    {
        $this->travelTo(now()->setDate(2025, 2, 5));
        $this->post('/pro/instances', $this->batch())->assertSessionHasNoErrors();
        [$item, $pending] = DeviceInstance::orderBy('id')->get();
        $path = '/pro/instances/'.$item->id;
        $this->get($path)->assertOk()->assertSee('Поступление на склад · <strong>—</strong>', false);

        foreach ([
            ['stored', '2025-01-31', 'А'],
            ['stored', '2025-02-01', 'Б'],
            ['setup', '2025-02-02', 'Б'],
            ['stored', '2025-02-03', 'В'],
            ['ready', '2025-02-04', 'В'],
        ] as $index => [$status, $date, $location]) {
            $this->put($path, [
                'revision' => $index + 1, 'status' => $status, 'occurred_on' => $date, 'location' => $location,
                'warehouse_id' => $this->warehouse->id,
            ])->assertSessionHasNoErrors();
        }

        $this->get('/pro/instances')->assertOk()->assertSee('Дата приёмки')
            ->assertSeeInOrder([
                DeviceInstance::number($pending->id), '<td data-value="">—</td>',
                DeviceInstance::number($item->id), '<td data-value="2025-01-31">31.01.2025</td>',
            ], false)->assertDontSee('03.02.2025');
        $this->get($path)->assertOk()->assertSee('Поступление на склад · <strong>31.01.2025</strong>', false);
        $this->get("/pro/instances/$pending->id")->assertOk()->assertSee('Поступление на склад · <strong>—</strong>', false);
    }

    public function test_first_receipt_uses_moscow_time_and_sorts_within_the_day(): void
    {
        $this->travelTo(now('UTC')->setDate(2025, 1, 30)->setTime(21, 5, 12));
        $this->post('/pro/instances', $this->batch())->assertSessionHasNoErrors();
        [$first, $second] = DeviceInstance::orderBy('id')->get();
        $receipt = ['revision' => 1, 'status' => 'stored', 'warehouse_id' => $this->warehouse->id, 'occurred_on' => '2025-01-31'];
        $this->put("/pro/instances/$first->id", $receipt)->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        $this->put("/pro/instances/$second->id", $receipt)->assertSessionHasNoErrors();
        $this->put("/pro/instances/$first->id", ['revision' => 2, 'location' => 'Б'] + $receipt)
            ->assertSessionHasNoErrors();

        $this->get('/pro/instances')->assertOk()->assertSeeInOrder([
            DeviceInstance::number($second->id), '<td data-value="2025-01-31 02:05:12">31.01.2025 02:05</td>',
            DeviceInstance::number($first->id), '<td data-value="2025-01-31 00:05:12">31.01.2025 00:05</td>',
        ], false);
        $this->get("/pro/instances/$first->id")->assertOk()
            ->assertSee('Поступление на склад · <strong>31.01.2025 00:05</strong>', false);
    }

    public function test_only_last_offer_archives_stock_and_relisting_preserves_inventory_and_photos(): void
    {
        $model = $this->model;
        $photo = $model->photos()->create(['path' => 'uploads/catalog/bulb.jpg']);
        $ozon = OfferWriter::append($model, ['url' => 'https://www.ozon.ru/product/123/']);
        $wb = OfferWriter::append($model, ['url' => 'https://www.wildberries.ru/catalog/456/detail.aspx']);
        $this->post('/pro/instances', ['quantity' => 1, 'status' => 'stored', 'warehouse_id' => $this->warehouse->id] + $this->batch())->assertSessionHasNoErrors();
        $item = $model->instances()->sole();
        $this->delete("/pro/catalog/models/$model->id")->assertSessionHas('error');
        $this->delete("/pro/catalog/offers/$ozon->id")->assertRedirect();
        $this->assertNull($model->refresh()->archived_at);
        $this->delete("/pro/catalog/offers/$wb->id")->assertSessionHas('status', 'Последнее предложение снято. Модель в архиве.');
        $this->assertNotNull($model->refresh()->archived_at);
        $this->get("/pro/catalog/models?model=$model->id")->assertOk()
            ->assertSee('data-archive-filter', false)->assertSee('data-archive="archived"', false)->assertSee('В архиве');
        $this->get("/pro/instances/$item->id")->assertOk()->assertSee('Лампа · В архиве')
            ->assertSee('Поступление на склад · <strong>01.01.2025</strong>', false);
        $this->delete("/pro/catalog/models/$model->id")->assertSessionHas('error');
        $catalog = '/pro/catalog/dev/ozon';
        $archived = $this->getJson($catalog)->assertJsonPath('models.0.archived', true)->json('models.0');
        $this->postJson("$catalog/$model->id", [
            'url' => 'https://www.ozon.ru/product/789/', 'price' => '125.00', 'model' => $archived,
        ])->assertOk()->assertJsonPath('panel', fn ($html) => ! str_contains($html, 'В архиве'));
        $this->assertNull($model->refresh()->archived_at);
        $this->assertSame($item->id, $model->instances()->sole()->id);
        $this->assertSame('stored', $item->refresh()->status);
        $this->assertSame(1, $item->events()->count());
        $this->assertModelExists($photo);
    }

    public function test_photos_only_come_from_earlier_instances_of_same_model(): void
    {
        Storage::fake('local');
        $this->model->photos()->create(['path' => 'uploads/catalog/bulb.jpg']);
        $file = fn () => UploadedFile::fake()->createWithContent('photo.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aLucAAAAASUVORK5CYII='));
        $this->post('/pro/instances', $this->batch() + ['photo' => $file()])->assertSessionHasNoErrors();
        [$a, $b, $c] = DeviceInstance::orderBy('id')->get();
        $this->assertSame($a->id, $c->photoSource());
        $this->get("/pro/instances/$b->id")->assertOk()->assertSee('Фото от '.DeviceInstance::number($a->id));
        $this->get("/pro/instances/$a->id/photo")->assertOk();
        $this->put("/pro/instances/$b->id", ['revision' => 1, 'status' => 'stored', 'warehouse_id' => $this->warehouse->id, 'photo' => $file(),
            'occurred_on' => '2025-01-03'])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $c->photoSource());
        $this->assertSame($a->id, $a->photoSource());
        $aUrl = route('pro.instances.photo', $a);
        $bUrl = route('pro.instances.photo', $b);
        $list = $this->get('/pro/instances', ['X-Pro-Panel' => 'instances'])->assertOk()
            ->assertDontSee('uploads/catalog/bulb.jpg')
            ->assertSeeInOrder([
                'data-unit="'.$c->id.'"',
                'data-unit="'.$b->id.'"', 'class="model-thumb" src="'.$bUrl.'"', 'class="thumb-pop"><img src="'.$bUrl.'"',
                'data-unit="'.$a->id.'"', 'class="model-thumb" src="'.$aUrl.'"', 'class="thumb-pop"><img src="'.$aUrl.'"',
            ], false);
        $this->assertSame(2, substr_count($list->getContent(), 'class="model-thumb"'));
        $other = $this->model->replicate();
        $other->save();
        $this->assertNull($other->instances()->create(['status' => 'stored', 'warehouse_id' => $this->warehouse->id])->photoSource());
        $this->actingAs(User::factory()->create(['login' => 'guest', 'status' => 'active']));
        $this->get("/pro/instances/$a->id/photo")->assertForbidden();
        $this->get('/pro/instances')->assertForbidden();
    }

    public function test_inventory_viewer_cannot_edit_or_read_catalog_offers(): void
    {
        $this->post('/pro/instances', $this->batch());
        $item = DeviceInstance::firstOrFail();
        $role = Role::create(['title' => 'Наблюдатель']);
        $this->put('/pro/roles/'.$role->id, [
            'title' => $role->title,
            'permissions' => [Action::whereHas('type', fn ($query) => $query->where('name', 'instances'))
                ->where('name', 'read')->firstOrFail()->id],
            'panels' => [\App\Models\Resource::where('object_key', 'instances')->firstOrFail()->id],
        ])->assertSessionHasNoErrors();
        $user = User::factory()->create(['login' => 'viewer', 'status' => 'active']);
        $user->roles()->attach($role);
        $this->actingAs($user)->get('/pro/instances')->assertOk()->assertDontSee('+ экземпляры')
            ->assertSee('Лампа · В архиве')->assertDontSee('data-open-panel="model"', false);
        $this->get("/pro/instances/$item->id")->assertOk()->assertDontSee('Модель и предложения');
        $this->get("/pro/instances/$item->id/issues")->assertOk()->assertDontSee('Зарегистрировать проблему');
        $this->post('/pro/instances', $this->batch())->assertForbidden();
        $this->put("/pro/instances/$item->id")->assertForbidden();
        $this->post("/pro/instances/$item->id/issues")->assertForbidden();
    }

    public function test_problems_belong_to_one_unit_and_require_a_solution(): void
    {
        $this->post('/pro/instances', $this->batch());
        [$a, $b] = DeviceInstance::orderBy('id')->get();
        $path = "/pro/instances/$a->id/issues";
        $this->get($path)->assertOk()->assertSee('Зарегистрировать проблему');
        $input = ['stage' => 'setup', 'kind' => 'Связь', 'description' => 'Не подключается',
            'detected_on' => '2025-01-02', 'status' => 'open'];
        $this->post($path, $input)->assertSessionHasNoErrors();
        $issue = DeviceIssue::firstOrFail();
        $this->get($path)->assertOk()->assertSee('Не подключается');
        $input['status'] = 'resolved';
        $this->put($path.'/'.$issue->id, $input)->assertSessionHasErrors('solution');
        $input['solution'] = 'Сброс';
        $input['revision'] = 1;
        $this->put("/pro/instances/$b->id/issues/$issue->id", $input)->assertNotFound();
        $this->put($path.'/'.$issue->id, $input)->assertSessionHasNoErrors();
        $this->assertNotNull($issue->refresh()->resolved_on);
        $this->put($path.'/'.$issue->id, ['revision' => 2, 'status' => 'open', 'solution' => null, 'blocking' => 1] + $input)->assertSessionHasNoErrors();
        $this->get($path)->assertOk()->assertSee('Сброс');
        $this->assertTrue($a->blockingIssues()->exists());
        $this->put($path.'/'.$issue->id, $input)->assertSessionHasErrors('revision');
    }
}
