<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Resource;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use LoadsMapAddress, RefreshDatabase;

    private array $fields = [
        'kind' => 'service', 'customer_path' => 'turnkey', 'revision' => 1, 'works' => ['electrical'],
        'status' => 'new', 'phone' => '+7 (999) 000-01-02', 'address_label' => 'Дом без привязки',
        'address_key' => '', 'address_version' => '', 'latitude' => '', 'longitude' => '',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->sole());
    }

    private function employee(string $type): Employee
    {
        $employee = Employee::create([
            'user_id' => User::factory()->create(['status' => 'active'])->id,
            'title' => 'Сотрудник '.$type, 'type' => $type, 'address' => 'Дом 1',
            'address_details' => [], 'latitude' => 57, 'longitude' => 39,
        ]);
        $role = Role::create(['title' => 'Работник '.$employee->id, 'is_system' => false]);
        $employee->user->roles()->attach($role);
        $permissions = Action::whereHas('type', fn ($q) => $q->where('name', 'orders'))->pluck('id', 'name');
        $this->put('/pro/roles/'.$role->id, ['title' => $role->title, 'panels' => [Resource::where('object_key', 'orders')->sole()->id],
            'permissions' => [$permissions['read'], $permissions['update']]])->assertSessionHasNoErrors();

        return $employee;
    }

    public function test_order_requires_address_and_phone_and_accepts_a_manual_address_until_located(): void
    {
        $this->get('/pro')->assertSee('data-key="orders"', false);
        $this->get('/pro/orders')->assertOk()->assertSee('data-open-panel="order"', false);
        $this->get('/pro/orders/create')->assertOk()->assertSee('data-manual')->assertSee('data-place-order');
        $this->post('/pro/orders')->assertSessionHasErrors(['phone', 'address_label', 'works']);
        foreach (['123', '+7 000 111-22-33 текст', '-------'] as $invalid) {
            $this->post('/pro/orders', ['phone' => $invalid] + $this->fields)->assertSessionHasErrors('phone');
        }
        $this->post('/pro/orders', ['longitude' => 39] + $this->fields)->assertSessionHasErrors('latitude');
        $this->post('/pro/orders', ['kind' => 'kit', 'delivery_address' => 'Дом 7'] + $this->fields)
            ->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame('Дом 7', $order->delivery_address);
        $this->assertSame('manual', $order->address_details['source']);
        $this->get('/pro/orders')->assertOk()->assertSee('Уточнить точку')->assertSee('Дом без привязки')
            ->assertSee('Комплект')->assertSee('tel:+79990000102')->assertDontSee('data-show-order');
        $this->get('/pro/map')->assertDontSee('data-order-id');

        $url = route('pro.orders.show', $order);
        $this->put($url, $this->loadAddress('Ярославль, дом 5') + [
            'unit_type' => 'apartment', 'unit_number' => '2А', 'intercom' => 'Код доступа',
            'latitude' => '57.610001', 'longitude' => '39.880002',
        ] + $this->fields)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Ярославль, дом 5, кв. 2А')->assertSee('data-show-order')->assertSee('Код доступа');
        $this->get('/pro/orders')->assertSee('data-show-order')->assertSee($url);
        $this->get('/pro/map')->assertOk()->assertSee('data-order-layer checked', false)->assertSee('data-order-id')
            ->assertSee('39.880002')->assertSee($url)->assertDontSee('Код доступа')->assertDontSee('кв. 2А')
            ->assertDontSee($this->fields['phone']);
    }

    public function test_assignment_requires_active_employee_at_or_above_minimum_level(): void
    {
        $courier = $this->employee('courier');
        $engineer = $this->employee('engineer');
        $this->post('/pro/orders', ['employee_id' => $courier->id] + $this->fields)->assertSessionHasErrors('employee_id');
        $this->post('/pro/orders', ['status' => 'in_progress'] + $this->fields)->assertSessionHasErrors('employee_id');
        $this->post('/pro/orders', ['employee_id' => $engineer->id] + $this->fields)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertTrue($engineer->is($order->employee));
        $this->put('/pro/employees/'.$engineer->id, $this->loadAddress('Ярославль, дом 5') + [
            'title' => 'Курьер', 'type' => 'courier', 'user_id' => $engineer->user_id,
            'latitude' => 57, 'longitude' => 39,
        ])->assertSessionHasErrors('type');
        $engineer->user->update(['status' => 'blocked']);
        $this->put('/pro/orders/'.$order->id, ['employee_id' => $engineer->id] + $this->fields)
            ->assertSessionHasErrors('employee_id');
        $this->put('/pro/orders/'.$order->id, ['employee_id' => $courier->id, 'works' => ['delivery']] + $this->fields)
            ->assertSessionHasNoErrors();
        $this->assertTrue($courier->is($order->refresh()->employee));
    }

    public function test_executor_only_sees_assigned_orders_and_can_only_advance_their_status(): void
    {
        $worker = $this->employee('electrician');
        $point = ['latitude' => 57, 'longitude' => 39];
        $this->post('/pro/orders', ['employee_id' => $worker->id, 'entrance' => 'Левый'] + $point + $this->fields)->assertSessionHasNoErrors();
        $own = Order::sole();
        $this->post('/pro/orders', ['phone' => '89991111111'] + $point + $this->fields)->assertSessionHasNoErrors();
        $other = Order::latest('id')->first();
        $url = route('pro.orders.show', $own);
        $hidden = route('pro.orders.show', $other);
        $role = Role::create(['title' => 'Исполнитель', 'is_system' => false]);
        $worker->user->roles()->attach($role);
        $permissions = Action::whereHas('type', fn ($query) => $query->where('name', 'orders'))->pluck('id', 'name');
        $this->put('/pro/roles/'.$role->id, [
            'title' => $role->title, 'panels' => [Resource::where('object_key', 'orders')->sole()->id],
            'permissions' => [$permissions['read'], $permissions['update']],
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['status' => 'active']));
        $this->get('/pro/orders')->assertForbidden();
        $this->get('/pro/map')->assertDontSee('data-order-layer');
        $this->actingAs($worker->user);
        $this->get('/pro/orders')->assertOk()->assertSee($url)->assertDontSee($other->phone)->assertDontSee('+ заказ');
        $this->get('/pro/map')->assertSee($url)->assertDontSee($hidden);
        $this->get($hidden)->assertNotFound();
        $this->get($url)->assertOk()->assertSee('Левый')->assertSee('Взять в работу');
        $this->post('/pro/orders', $this->fields)->assertForbidden();
        $this->put($url, $this->fields)->assertForbidden();
        $this->put($hidden.'/status', ['status' => 'in_progress'])->assertNotFound();
        $this->put($url.'/status', ['revision' => 1, 'status' => 'completed'])->assertSessionHasErrors('status');
        $this->put($url.'/status', ['revision' => 1, 'status' => 'in_progress', 'phone' => '89991111111'])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Завершить заказ');
        $this->put($url.'/status', ['revision' => 2, 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $own->refresh()->status);
        $this->assertSame($this->fields['phone'], $own->phone);
    }

    public function test_account_handover_keeps_closed_orders_with_original_account(): void
    {
        $worker = $this->employee('electrician');
        $old = $worker->user;
        $new = User::factory()->create(['status' => 'active']);
        $new->roles()->sync($old->roles->modelKeys());
        $assigned = ['employee_id' => $worker->id, 'latitude' => 57, 'longitude' => 39] + $this->fields;
        $this->post('/pro/orders', $assigned)->assertSessionHasNoErrors();
        $closed = Order::sole();
        $this->put("/pro/orders/$closed->id/status", ['status' => 'in_progress', 'revision' => 1])->assertSessionHasNoErrors();
        $this->put("/pro/orders/$closed->id/status", ['status' => 'completed', 'revision' => 2])->assertSessionHasNoErrors();
        $this->post('/pro/orders', $assigned)->assertSessionHasNoErrors();
        $active = Order::latest('id')->firstOrFail();
        $this->put("/pro/employees/$worker->id", $this->loadAddress('Ярославль, дом 5') + [
            'title' => $worker->title, 'type' => $worker->type, 'user_id' => $new->id, 'latitude' => 57, 'longitude' => 39,
        ])->assertSessionHasNoErrors();
        $this->actingAs($new);
        $this->get("/pro/orders/$closed->id")->assertNotFound();
        $this->get("/pro/orders/$active->id")->assertOk();
        $this->actingAs($old);
        $this->get("/pro/orders/$active->id")->assertNotFound();
        $this->get('/pro/map')->assertSee('data-pin-type="order-history" data-open-panel="order"', false)
            ->assertSee('data-order-layer value="order-history"', false);
    }
}
