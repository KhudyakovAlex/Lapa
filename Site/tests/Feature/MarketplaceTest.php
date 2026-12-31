<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_log_keeps_only_recent_aggregates_for_the_connected_owner(): void
    {
        $this->seed(AccessSeeder::class);
        $owner = User::where('login', 'admin')->firstOrFail();
        $this->actingAs($owner);
        $key = (string) Str::uuid();
        $this->post('/pro/marketplaces', ['shop' => 'wb', 'name' => 'Магазин', 'connection_key' => $key]);
        $run = ['connection_key' => $key, 'discover' => true, 'checked' => 4, 'changed' => 0, 'added' => 0, 'skipped' => 2];
        $this->postJson('/pro/marketplaces/1/runs', ['connection_key' => (string) Str::uuid()] + $run)->assertNotFound();
        $this->postJson('/pro/marketplaces/1/runs', ['failure' => 'Заказ клиента'] + $run)->assertUnprocessable();
        for ($i = 1; $i <= 31; $i++) {
            $this->postJson('/pro/marketplaces/1/runs', ['checked' => $i, 'failure' => 'read'] + $run)->assertOk();
        }
        $this->getJson('/pro/marketplaces/1/purchases')->assertJsonCount(30, 'runs')
            ->assertJsonPath('runs.0.failure', 'read')->assertJsonPath('runs.0.checked', 31)
            ->assertJsonPath('runs.29.checked', 2);
        $this->assertDatabaseCount('marketplace_purchases', 0);
        $this->assertDatabaseCount('device_instances', 0);
        $other = User::factory()->create();
        $other->roles()->attach($owner->roles()->firstOrFail());
        $this->actingAs($other)->getJson('/pro/marketplaces/1/purchases')->assertNotFound();
        $this->postJson('/pro/marketplaces/1/runs', $run)->assertNotFound();
    }

    public function test_only_confirmed_purchases_belong_to_their_owner_and_connection(): void
    {
        $this->seed(AccessSeeder::class);
        $owner = User::where('login', 'admin')->firstOrFail();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $url = '/pro/marketplaces';
        $key = (string) Str::uuid();
        $this->post($url, ['shop' => 'wb', 'name' => 'Склад', 'connection_key' => $key]);
        $id = DB::table('marketplace_accounts')->value('id');
        $endpoint = "$url/$id/purchases";
        $category = CatalogCategory::create(['title' => 'Свет']);
        $model = DeviceModel::create(['title' => 'Лампа', 'category_id' => $category->id]);
        DeviceOffer::create(['device_model_id' => $model->id, 'shop' => 'wb',
            'url' => 'https://www.wildberries.ru/catalog/123/detail.aspx']);
        $row = ['line_key' => str_repeat('a', 64), 'device_model_id' => $model->id,
            'title' => 'Только для владельца', 'product_id' => '123', 'quantity' => 1, 'amount' => '210.30'];
        $payload = ['connection_key' => $key, 'rows' => [$row, ['line_key' => str_repeat('b', 64)] + $row]];
        $this->getJson($endpoint)->assertOk()->assertJsonPath('offers.0.device_model_id', $model->id);
        $this->postJson($endpoint, ['connection_key' => 'old'] + $payload)->assertNotFound();
        foreach ([['quantity' => 0], ['amount' => '-1'], ['user_id' => 5], ['device_model_id' => 99999]] as $bad) {
            $this->postJson($endpoint, ['rows' => [$bad + $row, $payload['rows'][1]]] + $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('marketplace_purchases', 0);
        $this->postJson($endpoint, $payload)->assertOk()->assertJsonPath('added', 2);
        $this->postJson($endpoint, $payload)->assertOk()->assertJsonPath('added', 0);
        $this->getJson($endpoint)->assertJsonCount(2, 'imported')
            ->assertJsonPath('imported.'.$row['line_key'].'.quantity', 1);
        $secondKey = (string) Str::uuid();
        $this->post($url, ['shop' => 'wb', 'name' => 'Другой', 'connection_key' => $secondKey]);
        $second = DB::table('marketplace_accounts')->where('connection_key', $secondKey)->value('id');
        $this->getJson("$url/$second/purchases")->assertJsonCount(0, 'imported');
        $this->postJson("$url/$second/purchases", $payload)->assertNotFound();
        $this->actingAs($other)->postJson($endpoint, $payload)->assertForbidden();
        $other->roles()->attach(Role::where('is_system', true)->value('id'));
        $this->actingAs($other->fresh())->getJson($endpoint)->assertNotFound();
        $this->postJson($endpoint, $payload)->assertNotFound();
        $this->get($url)->assertOk()->assertDontSee($row['title']);
        $this->actingAs($owner)->delete("$url/$id")->assertRedirect();
        $this->get($url)->assertSee($row['title']);
        $this->postJson($endpoint, $payload)->assertNotFound();
        $this->assertDatabaseCount('marketplace_purchases', 2);
        $this->assertDatabaseHas('marketplace_purchases', ['marketplace_account_id' => null, 'user_id' => $owner->id]);
    }

    public function test_connections_are_private_and_multiple_accounts_are_supported(): void
    {
        $this->seed(AccessSeeder::class);
        $url = '/pro/marketplaces';
        $user = User::factory()->create();
        $admin = User::where('login', 'admin')->firstOrFail();
        $first = ['shop' => 'wb', 'name' => 'Рабочий', 'connection_key' => (string) Str::uuid()];
        $this->get($url)->assertRedirect('/pro/login');
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->post($url, $first)->assertForbidden();
        $user->roles()->attach(Role::where('is_system', true)->value('id'));

        $this->get('/pro')->assertSee('data-key="marketplaces"', false);
        $this->post($url, $first + ['user_id' => $admin->id])->assertRedirect($url)->assertSessionHasNoErrors();
        $this->post($url, ['name' => 'Второй', 'connection_key' => (string) Str::uuid()] + $first)->assertRedirect($url);
        $this->post($url, ['name' => 'Повтор'] + $first)->assertSessionHas('error');
        $this->post($url, ['connection_key' => (string) Str::uuid()] + $first)->assertSessionHas('error');
        $this->post($url, ['shop' => 'other', 'connection_key' => '123'] + $first)
            ->assertSessionHasErrors(['shop', 'connection_key']);
        $this->assertDatabaseCount('marketplace_accounts', 2);
        $this->assertDatabaseHas('marketplace_accounts', $first + ['user_id' => $user->id]);
        $this->get($url)->assertSee('Второй')->assertSee($first['connection_key']);
        $id = DB::table('marketplace_accounts')->where('name', 'Рабочий')->value('id');

        $this->actingAs($admin)->get($url)->assertDontSee('Второй')->assertDontSee($first['connection_key']);
        $this->delete($url.'/'.$id)->assertNotFound();
        $this->post($url, $first)->assertSessionMissing('error');
        $this->actingAs($user)->delete($url.'/'.$id)->assertRedirect($url);
        $this->assertDatabaseMissing('marketplace_accounts', ['id' => $id]);
        $this->assertDatabaseHas('marketplace_accounts', $first + ['user_id' => $admin->id]);
    }
}
