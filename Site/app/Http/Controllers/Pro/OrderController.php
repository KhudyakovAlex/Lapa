<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Order;
use App\Services\AddressMap\AddressSelection;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = Order::accessibleTo($request->user())->with('employee:id,title')->latest('id')->get();

        return view('pro.orders.index', ['orders' => $orders, 'canEdit' => $this->canEdit($request)]);
    }

    public function create(Request $request)
    {
        return $this->card($request, new Order(['status' => 'new']));
    }

    public function show(Request $request, int $order)
    {
        return $this->card($request, Order::accessibleTo($request->user())->findOrFail($order));
    }

    private function canEdit(Request $request): bool
    {
        return $request->user()->hasPermission('orders', 'all') && $request->user()->hasPermission('orders', 'update');
    }

    private function card(Request $request, Order $order)
    {
        $canEdit = $this->canEdit($request);
        $employees = $canEdit ? Employee::whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->orWhere('id', $order->employee_id)->orderBy('title')->get(['id', 'type', 'title']) : collect();

        return view('pro.orders.card', compact('order', 'employees', 'canEdit'));
    }

    public function store(Request $request)
    {
        return $this->update($request, new Order);
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate(AddressSelection::rules(allowManual: true) + [
            'address_label' => ['required_without:address_key', 'nullable', 'string', 'max:500'],
            'latitude' => ['required_with:longitude', 'nullable', 'numeric', 'between:-85.051128,85.051128'],
            'longitude' => ['required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?(?:[ ()-]*[0-9]){10,15}$/D'],
            'kind' => ['required', Rule::in(array_keys(Order::KINDS))],
            'customer_path' => ['required', Rule::in(array_keys(Order::PATHS))],
            'required_type' => ['required', Rule::in(array_keys(Employee::LEVELS))],
            'status' => ['required', Rule::in(array_keys(Order::STATUSES))],
            'employee_id' => ['required_if:status,in_progress,completed', 'nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:3000'],
        ], [
            'address_label.required_without' => 'Укажите адрес выезда.',
            'address_version.*' => 'Выберите здание заново.',
            'latitude.*' => 'Проверьте широту точки.',
            'longitude.*' => 'Проверьте долготу точки.',
            'phone.*' => 'Укажите телефон с кодом города или оператора, от 10 до 15 цифр.',
            'employee_id.*' => 'Выберите исполнителя для этого этапа.',
            'required_type.*' => 'Выберите минимальный уровень исполнителя.',
            'customer_path.*' => 'Выберите путь клиента.',
            'kind.*' => 'Выберите вид заказа.',
            'status.*' => 'Выберите статус заказа.',
        ]);
        $address = isset($data['address_key']) ? AddressSelection::resolve($data) : AddressSelection::manual($data);
        $fields = Arr::only($data, ['phone', 'kind', 'customer_path', 'required_type', 'status', 'delivery_address', 'description']);
        foreach (['latitude', 'longitude', 'employee_id'] as $name) {
            $fields[$name] = $data[$name] ?? null;
        }

        DB::transaction(function () use ($order, $fields, $address) {
            if ($fields['employee_id'] !== null) {
                $employee = Employee::whereHas('user', fn ($query) => $query->where('status', 'active'))
                    ->lockForUpdate()->find($fields['employee_id']);
                if (! $employee || Employee::LEVELS[$employee->type] < Employee::LEVELS[$fields['required_type']]) {
                    throw ValidationException::withMessages(['employee_id' => 'Выберите действующего сотрудника нужного уровня или выше.']);
                }
            }
            $order->fill($fields + $address)->save();
        });

        return to_route('pro.orders.show', $order)->with('status', 'Заказ сохранён.');
    }

    public function advance(Request $request, int $order)
    {
        DB::transaction(function () use ($request, $order) {
            $record = Order::accessibleTo($request->user())->lockForUpdate()->findOrFail($order);
            $next = $record->nextStatus();
            if (! $next || ! $record->employee_id || $request->input('status') !== $next) {
                throw ValidationException::withMessages(['status' => 'Проверьте текущий этап заказа.']);
            }
            $record->update(['status' => $next]);
        });

        return to_route('pro.orders.show', $order)->with('status', 'Этап заказа изменён.');
    }
}
