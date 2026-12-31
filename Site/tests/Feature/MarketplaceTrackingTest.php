<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\MarketplacePurchase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketplaceTrackingTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    private string $key;

    private string $line;

    private string $alerts = '/pro/marketplaces/alerts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $user = User::where('login', 'admin')->firstOrFail();
        $this->actingAs($user);
        $this->key = (string) Str::uuid();
        $this->line = str_repeat('b', 64);
        $this->post('/pro/marketplaces', ['shop' => 'wb', 'name' => 'Склад', 'connection_key' => $this->key]);
        $this->path = '/pro/marketplaces/'.DB::table('marketplace_accounts')->value('id');
        $model = CatalogCategory::create(['title' => 'Свет'])->models()->create(['title' => 'Лампа']);
        $this->postJson($this->path.'/purchases', ['connection_key' => $this->key, 'rows' => [[
            'line_key' => $this->line, 'device_model_id' => $model->id, 'title' => 'Лампа',
            'quantity' => 1, 'status' => 'В пути', 'amount' => '120.00',
        ]]])->assertOk();
    }

    private function payload(string $status, int $revision = 0): array
    {
        return ['connection_key' => $this->key, 'rows' => [[
            'line_key' => $this->line, 'status_revision' => $revision, 'status' => $status,
        ]]];
    }

    public function test_changes_are_ordered_and_deduplicated_and_never_receive_stock(): void
    {
        $url = $this->path.'/tracking';
        $purchase = MarketplacePurchase::firstOrFail();
        $card = '/pro/marketplaces/purchases/'.$purchase->id;
        $this->post($card.'/units', ['units_per_pack' => 1, 'amount' => '120', 'occurred_on' => '2025-01-02'])->assertRedirect();
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'targets')->assertJsonPath('targets.0.line_key', $this->line)
            ->assertJsonMissingPath('targets.0.title')->assertJsonPath('targets.0.status_revision', 0);
        $this->postJson($url, $this->payload('В пути'))->assertJsonPath('changed', 0);
        $this->postJson($url, $this->payload('Ждет вас', 1))->assertJsonPath('changed', 1);
        $this->postJson($url, $this->payload('В пути', 1))->assertJsonCount(0, 'checked');
        $this->postJson($url, $this->payload('ЖДЁТ ВАС', 2))->assertJsonPath('changed', 0);
        $this->postJson($url, $this->payload('Неизвестный текст', 3))->assertJsonCount(0, 'checked');
        $this->assertSame('Ждёт вас', $purchase->refresh()->observed_status);
        $this->assertSame('В пути', $purchase->status);
        $this->assertSame('incoming', $purchase->instances()->value('status'));
        $this->assertDatabaseCount('device_instance_events', 2);
        $this->get($card)->assertOk()->assertSee('В пути → Ждёт вас');
        $this->get('/pro/marketplaces')->assertOk()->assertSee('Ждёт вас')->assertSee('Автопроверка');
        $alert = $this->getJson($this->alerts)->assertJsonPath('count', 1)
            ->assertJsonPath('events.0.status', 'Ждёт вас')->json('events.0.id');
        $this->postJson($url, $this->payload('Получено 01 января', 3))->assertJsonPath('changed', 1);
        $this->postJson($this->alerts, ['ids' => [$alert]])->assertJsonPath('count', 1)
            ->assertJsonPath('events.0.status', 'Получено');
        $this->assertDatabaseCount('marketplace_status_events', 2);
        $this->assertSame('incoming', $purchase->instances()->value('status'));
    }

    public function test_dispatch_only_moves_pending_units_and_summary_tracks_partial_pickup(): void
    {
        $purchase = MarketplacePurchase::firstOrFail();
        $card = '/pro/marketplaces/purchases/'.$purchase->id;
        $summary = '/pro/marketplaces/summary';
        $url = $this->path.'/tracking';
        $today = now('Europe/Moscow')->toDateString();
        $this->post($card.'/units', ['units_per_pack' => 3, 'amount' => '100.01', 'occurred_on' => '2025-01-02'])->assertRedirect();
        [$a, $b, $c] = $purchase->instances;
        $this->post($card.'/movement', ['units' => [$a->id => 1], 'status' => 'cancelled', 'occurred_on' => $today])->assertRedirect();
        $this->postJson($url, $this->payload('Ожидаем завтра'))->assertJsonCount(0, 'moved');
        $this->postJson($url, $this->payload('В пути', 0))->assertJsonCount(0, 'checked');
        $this->assertSame('ordered', $b->refresh()->status);
        $this->postJson($url, $this->payload('Отправлен', 1))->assertJsonPath('moved.'.$purchase->id, 2);
        $this->postJson($url, $this->payload('В пути', 2))->assertJsonCount(0, 'moved');
        $this->assertSame('cancelled', $a->refresh()->status);
        $this->assertSame(2, $b->events()->count());
        $this->assertSame(2, $c->refresh()->revision);
        $this->getJson($summary)->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, '66,67 ₽'));
        $this->post($card.'/pickup', ['pickup_place' => 'ПВЗ у дома'])->assertRedirect();
        $this->postJson($url, $this->payload('Ждет вас', 3))->assertOk();
        $this->get('/pro/marketplaces')->assertSee('Пора забирать')->assertSee('ПВЗ у дома')->assertSee('Лампа · 2 шт.');
        $warehouse = Warehouse::create(['title' => 'Основной', 'address' => 'Тест, д. 1', 'latitude' => 57, 'longitude' => 40]);
        $this->post($card.'/movement', ['units' => [$b->id => 2], 'status' => 'stored', 'warehouse_id' => $warehouse->id, 'occurred_on' => $today])->assertRedirect();
        $this->get('/pro/marketplaces')->assertSee('Лампа · 1 шт.')->assertSee('Принято<strong>1 шт.', false);
        $this->postJson($url, $this->payload('В пути', 4))->assertJsonCount(0, 'moved');
        $this->assertSame('stored', $b->refresh()->status);
        $this->get('/pro/marketplaces')->assertDontSee('Пора забирать')->assertSee('33,33 ₽');
        $other = User::factory()->create();
        $other->roles()->attach(Role::where('is_system', true)->value('id'));
        $this->actingAs($other)->getJson($summary)->assertOk()->assertJsonPath('html', fn ($html) => ! str_contains($html, '33,33'));
        $this->post($card.'/pickup', ['pickup_place' => 'Чужой ПВЗ'])->assertNotFound();
    }

    public function test_verified_dispatch_before_registration_is_applied_once_on_creation(): void
    {
        $purchase = MarketplacePurchase::firstOrFail();
        $this->postJson($this->path.'/tracking', $this->payload('В пути'))->assertJsonCount(0, 'moved');
        $card = '/pro/marketplaces/purchases/'.$purchase->id;
        $batch = ['units_per_pack' => 1, 'amount' => '120', 'occurred_on' => '2025-01-02'];
        $this->post($card.'/units', $batch)->assertRedirect();
        $this->post($card.'/units', $batch)->assertRedirect();
        $this->assertSame('incoming', $purchase->instances()->value('status'));
        $this->assertDatabaseCount('device_instance_events', 2);
        $this->get($card)->assertSee('data-camera', false)->assertSee('capture="environment"', false);
    }

    public function test_large_dispatch_keeps_a_single_transition_per_unit(): void
    {
        $purchase = MarketplacePurchase::firstOrFail();
        $this->post('/pro/marketplaces/purchases/'.$purchase->id.'/units', [
            'units_per_pack' => 501, 'amount' => '501', 'occurred_on' => '2025-01-02',
        ])->assertRedirect();
        $this->postJson($this->path.'/tracking', $this->payload('В пути'))->assertJsonPath('moved.'.$purchase->id, 501);
        $this->postJson($this->path.'/tracking', $this->payload('В пути', 1))->assertJsonCount(0, 'moved');
        $this->assertSame(501, $purchase->instances()->where('status', 'incoming')->where('revision', 2)->count());
        $this->assertDatabaseCount('device_instance_events', 1002);
    }

    public function test_tracking_is_scoped_to_account_and_owner_and_suspends_after_unlink(): void
    {
        $url = $this->path.'/tracking';
        $payload = $this->payload('Задерживается');
        $this->postJson($url, ['connection_key' => 'other'] + $payload)->assertNotFound();
        $mixed = $payload;
        $mixed['rows'][] = ['line_key' => str_repeat('a', 64)] + $payload['rows'][0];
        $this->postJson($url, $mixed)->assertNotFound();
        $mixed['rows'][0]['title'] = 'Личная покупка';
        $this->postJson($url, $mixed)->assertUnprocessable();
        $this->assertDatabaseCount('marketplace_status_events', 0);
        $this->postJson($url, $payload)->assertOk();
        $id = DB::table('marketplace_status_events')->value('id');
        $owner = auth()->user();
        $other = User::factory()->create();
        $this->actingAs($other)->getJson($url)->assertForbidden();
        $other->roles()->attach(Role::where('is_system', true)->value('id'));
        $this->actingAs($other->fresh())->getJson($url)->assertNotFound();
        $this->postJson($url, $payload)->assertNotFound();
        $this->getJson($this->alerts)->assertJsonPath('count', 0);
        $this->postJson($this->alerts, ['ids' => [$id]])->assertJsonPath('count', 0);
        $this->actingAs($owner)->delete($this->path)->assertRedirect();
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $payload)->assertNotFound();
        $this->getJson($this->alerts)->assertJsonPath('count', 1);
    }
}
