<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Kit;
use App\Models\Order;
use App\Models\Warehouse;
use App\Services\AddressMap\AddressSelection;
use App\Services\KitDelivery;
use App\Services\ProAccess;
use App\Services\ProHistory;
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
        DB::transaction(function () use (&$order, $fields, $address, $data, $request) {
            if ($order->exists) {
                $order = Order::lockForUpdate()->findOrFail($order->id);
                $this->version($order, $request);
            }
            $previous = $order->status ?? 'new';
            $before = $order->employee_id;
            $priorVisit = $order->visit_from?->format('d.m.Y H:i').' – '.$order->visit_to?->format('H:i');
            $order->fill($fields + $address);
            if ($order->visit_from && $order->visit_to && $order->visit_to <= $order->visit_from) {
                throw ValidationException::withMessages(['visit_to' => 'Окончание выезда должно быть позже начала.']);
            }
            $order->required_type = $order->minimum();
            $exception = in_array($previous, ['completed', 'cancelled'], true)
                || ($previous !== $order->status && ! in_array([$previous, $order->status], [['new', 'in_progress'], ['in_progress', 'completed']], true))
                || ($order->exists && $order->getRawOriginal('visit_from') && $order->isDirty(['visit_from', 'visit_to']));
            if ($exception && blank($data['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => 'Укажите причину исключения, переноса или изменения закрытого заказа.']);
            }
            $closed = in_array($previous, ['completed', 'cancelled'], true);
            if ($closed && in_array($order->status, ['completed', 'cancelled'], true)) {
                if ($order->isDirty('employee_id')) {
                    throw ValidationException::withMessages(['employee_id' => 'Сначала откройте заказ повторно для переназначения.']);
                }
            } elseif ($order->status === 'cancelled') {
                $order->assigned_user_id = $order->employee?->user_id;
            } else {
                $order->assigned_user_id = null;
                $order->checkWorker();
            }
            $order->revision = ($order->revision ?? 0) + 1;
            $created = ! $order->exists;
            if ($created) {
                $order->save();
            }
            KitDelivery::apply($order, $request->boolean('handover'));
            $order->save();
            ProHistory::record($order, $created ? 'Создание заказа' : 'Изменение заказа', [
                'Этап' => Order::STATUSES[$previous].' → '.Order::STATUSES[$order->status],
                'Исполнитель №' => ($before ?? '—').' → '.($order->employee_id ?? '—'),
                'Прежний визит' => $priorVisit === ' – ' ? null : $priorVisit, 'Визит с' => $order->visit_from?->format('d.m.Y H:i'),
                'до' => $order->visit_to?->format('d.m.Y H:i'), 'Причина' => $data['reason'] ?? null, 'Комплект' => $order->kit_id,
            ]);
        }, 3);

        return to_route('pro.orders.show', $order)->with('status', 'Заказ сохранён.');
    }

    private function version(Order $order, Request $request): void
    {
        if ($request->integer('revision') !== $order->revision) {
            throw ValidationException::withMessages(['revision' => 'Заказ изменился. Откройте свежую карточку перед повторным сохранением.']);
        }
    }

    public function receive(Request $request, int $order)
    {
        abort_unless(Warehouse::visibleTo($request->user()), 403);
        $data = $request->validate(['warehouse_id' => ['required', 'integer', 'exists:warehouses,id']]);
        DB::transaction(function () use ($order, $request, $data) {
            $record = Order::lockForUpdate()->findOrFail($order);
            $this->version($record, $request);
            KitDelivery::receive($record, $data['warehouse_id']);
        }, 3);

        return to_route('pro.orders.show', $order)->with('status', 'Возврат принят.');
    }

    public function advance(Request $request, int $order)
    {
        DB::transaction(function () use ($request, $order) {
            $record = Order::accessibleTo($request->user())->lockForUpdate()->findOrFail($order);
            $this->version($record, $request);
            $next = $record->nextStatus();
            if ($request->input('status') === 'attempt' && $record->status === 'in_progress') {
                $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
                ProHistory::record($record, 'Неудачный выезд', ['Причина' => $data['reason'], 'Визит' => $record->visit_from?->format('d.m.Y H:i')]);
                $record->visit_from = $record->visit_to = null;
                $record->status = 'new';
                $record->revision++;
                $record->save();

                return;
            }
            if (! $next || ! $record->employee_id || $request->input('status') !== $next) {
                throw ValidationException::withMessages(['status' => 'Проверьте текущий этап заказа.']);
            }
            $record->checkWorker();
            $record->status = $next;
            KitDelivery::apply($record, $request->boolean('handover'));
            $record->revision++;
            $record->save();
            ProHistory::record($record, Order::STATUSES[$next], ['Комплект' => $record->kit_id]);
        });

        return to_route('pro.orders.show', $order)->with('status', 'Этап заказа изменён.');
    }
}
