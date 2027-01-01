<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Kit;
use App\Models\Order;
use App\Models\Warehouse;
use App\Services\AddressMap\AddressSelection;
use App\Services\OrderWorkflow;
use App\Services\ProAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
        $employees = collect();
        if ($canEdit) {
            $employees = Employee::with('user:id,login,status')->orderBy('title')->get();
            $request->attributes->get(ProAccess::class)?->preload($employees->pluck('user_id')->filter()->all());
            $employees = $employees->filter(fn ($worker) => $worker->canExecute());
        }
        if ($canEdit && $order->employee_id && in_array($order->status, ['completed', 'cancelled'], true) && ! $employees->contains('id', $order->employee_id)) {
            $employees->push($order->employee);
        }
        $kits = $canEdit && $request->user()->hasPanel('kits') && $request->user()->hasPermission('kits', 'read')
            ? Kit::with('hub')->orderBy('title')->get() : null;
        $warehouses = Warehouse::choices($request->user());

        return view('pro.orders.card', compact('order', 'employees', 'canEdit', 'kits', 'warehouses'));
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
            'works' => ['required', 'array', 'min:1'],
            'works.*' => ['required', 'distinct', Rule::in(array_keys(Order::WORKS))],
            'revision' => [$order->exists ? 'required' : 'nullable', 'integer'],
            'visit_from' => ['nullable', 'required_with:visit_to', 'date_format:Y-m-d\\TH:i'],
            'visit_to' => ['nullable', 'required_with:visit_from', 'date_format:Y-m-d\\TH:i', 'after:visit_from'],
            'kit_id' => ['nullable', 'integer', 'exists:kits,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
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
            'works.required' => 'Выберите необходимые работы.',
            'customer_path.*' => 'Выберите путь клиента.',
            'kind.*' => 'Выберите вид заказа.',
            'status.*' => 'Выберите статус заказа.',
        ]);
        $address = isset($data['address_key']) ? AddressSelection::resolve($data) : AddressSelection::manual($data);
        $fields = Arr::only($data, ['phone', 'kind', 'customer_path', 'works', 'visit_from', 'visit_to', 'status', 'delivery_address', 'description', 'kit_id']);
        foreach (['latitude', 'longitude', 'employee_id'] as $name) {
            $fields[$name] = $data[$name] ?? null;
        }

        if ($data['customer_path'] === 'installation' && ! in_array('electrical', $fields['works'], true)) {
            throw ValidationException::withMessages(['works' => 'Для комплекта с электромонтажом включите электромонтаж.']);
        }
        if (! array_intersect(['simple', 'electrical', 'setup'], $fields['works'])) {
            $fields['delivery_address'] = null;
        }
        if (array_key_exists('kit_id', $fields) && $fields['kit_id'] != $order->kit_id) {
            abort_unless($request->user()->hasPanel('kits') && $request->user()->hasPermission('kits', 'read'), 403);
        }
        $order = OrderWorkflow::save(
            $order->id, $request->integer('revision'), $fields + $address,
            $data['reason'] ?? null, $request->boolean('handover'),
        );

        return to_route('pro.orders.show', $order)->with('status', 'Заказ сохранён.');
    }

    public function receive(Request $request, int $order)
    {
        abort_unless(Warehouse::visibleTo($request->user()), 403);
        $data = $request->validate(['warehouse_id' => ['required', 'integer', 'exists:warehouses,id']]);
        OrderWorkflow::receive($order, $request->integer('revision'), $data['warehouse_id']);

        return to_route('pro.orders.show', $order)->with('status', 'Возврат принят.');
    }

    public function advance(Request $request, int $order)
    {
        OrderWorkflow::advance(
            $request->user(), $order, $request->integer('revision'),
            $request->only(['status', 'reason']), $request->boolean('handover'),
        );

        return to_route('pro.orders.show', $order)->with('status', 'Этап заказа изменён.');
    }
}
