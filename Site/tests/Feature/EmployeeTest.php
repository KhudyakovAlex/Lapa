<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use LoadsMapAddress, RefreshDatabase;

    private array $fields;

    private User $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->actingAs(User::where('login', 'admin')->sole());
        $this->account = User::factory()->create(['login' => 'courier1', 'status' => 'active']);
        $this->fields = $this->loadAddress('Ярославль, дом 5') + [
            'title' => 'Тестовый сотрудник', 'type' => 'courier', 'user_id' => $this->account->id,
            'latitude' => '57.610001', 'longitude' => '39.880002',
        ];
    }

    public function test_exactly_one_type_and_a_unique_pro_account_are_required(): void
    {
        $url = '/pro/employees';
        $this->get('/pro')->assertOk()->assertSee('data-key="employees"', false);
        $this->get($url.'/create')->assertOk()->assertSee('courier1')->assertSee('Курьер')
            ->assertSee('Электрик')->assertSee('Инженер умного дома')->assertSee('data-address-editor')
            ->assertSee('data-place-employee')->assertDontSee('Жорж');
        $this->post($url)->assertSessionHasErrors(['type', 'title', 'user_id', 'latitude', 'longitude', 'address_key']);
        foreach (['other', ['courier', 'engineer']] as $type) {
            $this->post($url, ['type' => $type] + $this->fields)->assertSessionHasErrors('type');
        }
        $this->post($url, ['user_id' => 99999] + $this->fields)->assertSessionHasErrors('user_id');
        $this->account->update(['status' => 'blocked']);
        $this->get($url.'/create')->assertDontSee('courier1');
        $this->post($url, $this->fields)->assertSessionHasErrors('user_id');
        $this->account->update(['status' => 'active']);
        $this->post($url, $this->fields)->assertSessionHasNoErrors();
        $employee = $this->account->employee;
        $path = $url.'/'.$employee->id;
        $this->get($url.'/create')->assertDontSee('courier1');
        $this->post($url, $this->fields)->assertSessionHasErrors('user_id');
        $second = User::factory()->create(['status' => 'active']);
        $this->post($url, ['user_id' => $second->id] + $this->fields)->assertSessionHasNoErrors();
        $this->put($path, ['user_id' => $second->id] + $this->fields)->assertSessionHasErrors('user_id');
        foreach (['electrician', 'engineer'] as $type) {
            $this->put($path, ['type' => $type] + $this->fields)->assertSessionHasNoErrors();
            $this->assertSame($type, $employee->refresh()->type);
        }
        $this->assertFalse($this->account->roles()->exists());
        $this->account->update(['status' => 'disabled']);
        $this->get($path)->assertOk()->assertSee('вход закрыт')->assertSee('courier1');
        $this->put($path, $this->fields)->assertSessionHasNoErrors();
        $this->assertSame($this->account->id, $employee->refresh()->user_id);
    }

    public function test_employee_location_and_layer_require_employee_access(): void
    {
        $url = '/pro/employees';
        $this->post($url, ['address_key' => 'absent', 'latitude' => 100] + $this->fields)->assertSessionHasErrors('latitude');
        $this->post($url, ['address_key' => 'absent'] + $this->fields)->assertSessionHasErrors('address_key');
        $this->post($url, ['unit_type' => 'office', 'unit_number' => '42', 'intercom' => 'Код доступа'] + $this->fields)
            ->assertSessionHasNoErrors();
        $employee = Employee::sole();
        $path = $url.'/'.$employee->id;
        $this->assertSame('Ярославль, дом 5, офис 42', $employee->address);
        $this->get($url)->assertOk()->assertSee('Курьер')->assertSee('courier1')->assertSee('data-show-employee')
            ->assertSee('data-pin-type="courier">'.$employee->id.'</td>', false);
        $this->get($path)->assertOk()->assertSee('Код доступа')->assertSee('data-show-employee');
        $this->get('/pro/map')->assertOk()->assertSee('data-employee-layer checked', false)
            ->assertSee('checked value="courier"', false)->assertSee('checked value="electrician"', false)
            ->assertSee('checked value="engineer"', false)->assertSee('Курьеры')->assertSee('Электрики')
            ->assertSee('Инженеры умного дома')->assertSee('data-pin-type="courier"', false)
            ->assertSee('Курьер">'.$employee->id.'</a>', false)
            ->assertSee('data-employee-pins')->assertSee('Тестовый сотрудник')->assertSee('39.880002')
            ->assertSee(route('pro.employees.show', $employee))->assertDontSee('Код доступа')->assertDontSee('офис 42');
        $this->actingAs($this->account);
        $this->get('/pro')->assertDontSee('data-key="employees"', false);
        $this->get('/pro/map')->assertOk()->assertDontSee('data-employee-layer')->assertDontSee('Тестовый сотрудник');
        $this->get($url)->assertForbidden();
        $this->get($path)->assertForbidden();
        $this->post($url, $this->fields)->assertForbidden();
        $this->put($path, $this->fields)->assertForbidden();
    }
}
