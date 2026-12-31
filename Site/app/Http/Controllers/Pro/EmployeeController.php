<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Order;
use App\Models\User;
use App\Services\AddressMap\AddressSelection;
use App\Services\ProHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{
    public function index()
    {
        return view('pro.employees.index', [
            'employees' => Employee::with('user:id,login,status')->orderBy('id')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->show($request, new Employee);
    }

    public function show(Request $request, Employee $employee)
    {
        $canEdit = $request->user()->hasPermission('employees', 'update');
        $accounts = $canEdit
            ? User::where('status', 'active')->doesntHave('employee')->orderBy('login')->get(['id', 'login', 'status'])
            : collect();
        if ($employee->exists) {
            $accounts->prepend($employee->user);
        }

        return view('pro.employees.card', compact('employee', 'accounts', 'canEdit'));
    }

    public function store(Request $request)
    {
        $employee = Employee::create($this->fields($request));

        return to_route('pro.employees.show', $employee)->with('status', 'Сотрудник добавлен.');
    }

    public function update(Request $request, Employee $employee)
    {
        $fields = $this->fields($request, $employee);
        DB::transaction(function () use ($employee, $fields) {
            $current = Employee::lockForUpdate()->findOrFail($employee->id);
            $higher = array_keys(array_filter(Employee::LEVELS, fn ($level) => $level > Employee::LEVELS[$fields['type']]));
            if ($higher && Order::where('employee_id', $current->id)->whereIn('status', ['new', 'in_progress'])
                ->whereIn('required_type', $higher)->exists()) {
                throw ValidationException::withMessages(['type' => 'Сначала переназначьте активные заказы более высокого уровня.']);
            }
            $changed = $current->user_id != $fields['user_id'];
            $current->update($fields);
            if ($changed) {
                foreach (Order::where('employee_id', $current->id)->whereIn('status', ['new', 'in_progress'])->lockForUpdate()->get() as $order) {
                    $previous = $order->assigned_user_id;
                    $order->checkWorker();
                    $order->revision++;
                    $order->save();
                    ProHistory::record($order, 'Передача активного заказа', ['Прежний аккаунт' => $previous, 'Новый аккаунт' => $order->assigned_user_id]);
                }
            }
        });

        return to_route('pro.employees.show', $employee)->with('status', 'Сотрудник сохранён.');
    }

    private function fields(Request $request, ?Employee $employee = null): array
    {
        $account = Rule::exists('users', 'id');
        if (! $employee || $employee->user_id !== $request->integer('user_id')) {
            $account->where('status', 'active');
        }
        $data = $request->validate(AddressSelection::rules() + [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(array_keys(Employee::TYPES))],
            'user_id' => ['bail', 'required', 'integer', $account, Rule::unique('employees')->ignore($employee?->id)],
            'latitude' => ['required', 'numeric', 'between:-85.051128,85.051128'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'title.required' => 'Укажите ФИО сотрудника.',
            'type.*' => 'Выберите один из трёх типов сотрудника.',
            'user_id.required' => 'Выберите аккаунт Lapa Pro.',
            'user_id.exists' => 'Выберите действующий аккаунт Lapa Pro.',
            'user_id.unique' => 'Этот аккаунт уже привязан к другому сотруднику.',
            'address_key.required' => 'Выберите здание из подсказок адресной базы.',
            'address_version.required' => 'Выберите здание из подсказок адресной базы.',
            'unit_type.required_with' => 'Укажите тип помещения.',
            'latitude.required' => 'Выберите точку на карте или укажите координаты.',
            'longitude.required' => 'Выберите точку на карте или укажите координаты.',
        ]);

        return $request->only(['title', 'type', 'user_id', 'latitude', 'longitude']) + AddressSelection::resolve($data);
    }
}
