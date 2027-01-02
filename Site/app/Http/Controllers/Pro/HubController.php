<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\HubFirmwareVersion;
use App\Models\HubModel;
use App\Models\Warehouse;
use App\Services\KitDelivery;
use App\Services\ProHistory;
use App\Services\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HubController extends Controller
{
    public function index(Request $request)
    {
        return view('pro.hubs.index', [
            'hubs' => Hub::with(['hubModel', 'firmwareVersion', 'warehouse:id,title'])->orderBy('title')->orderBy('id')->get(),
            'showWarehouse' => Warehouse::visibleTo($request->user()),
        ]);
    }

    public function create()
    {
        return $this->card(new Hub);
    }

    public function show(Request $request, Hub $hub)
    {
        $user = $request->user();
        $kits = $user->hasPanel('kits') && $user->hasPermission('kits', 'read')
            ? $hub->kits()->orderBy('title')->orderBy('id')->get(['id', 'title'])
            : null;

        if ($user->hasPanel('instances') && $user->hasPermission('instances', 'read')) {
            $hub->load(['parts.model.category', 'hubModel.slots.partModel.category', 'hubModel.slots.alternatives']);
            if ($hub->hubModel && $hub->status !== 'retired' && $user->hasPermission('hubs', 'update')) {
                $available = DeviceInstance::where('status', 'stored')
                    ->where('warehouse_id', $hub->warehouse_id)
                    ->whereIn('device_model_id', $hub->hubModel->slots->flatMap(fn ($slot) => $slot->allowedIds())->unique())
                    ->doesntHave('hubs')->doesntHave('blockingIssues')->with('model')->orderBy('id')->get();
            }
        }

        return $this->card($hub, $kits, $available ?? null);
    }

    public function store(Request $request)
    {
        $hub = Hub::create($this->fields($request));

        return redirect()->route('pro.hubs.show', $hub)->with('status', 'Хаб добавлен.');
    }

    public function update(Request $request, Hub $hub)
    {
        if ($request->has('movement')) {
            abort_unless(Warehouse::visibleTo($request->user()), 403);
            StockTransfer::move($request, $hub);

            return back()->with('status', 'Перемещение зарегистрировано.');
        }
        $fields = $this->fields($request, $hub);
        DB::transaction(function () use ($hub, $fields, $request) {
            $current = Hub::lockForUpdate()->findOrFail($hub->id);
            if (isset($fields['status']) && ! isset($current->availableStatuses()[$fields['status']])) {
                $message = $current->status === 'retired'
                    ? 'Списанный хаб нельзя вернуть в работу.'
                    : 'Перед вводом в эксплуатацию проверьте хаб и сохраните состояние «Готов».';
                throw ValidationException::withMessages(['status' => $message]);
            }
            $previous = $current->status;
            $current->fill($fields);
            if ($current->destination_id || ($current->warehouse_id && $current->getOriginal('warehouse_id') && $current->isDirty('warehouse_id'))) {
                throw ValidationException::withMessages(['warehouse_id' => 'Для смены склада используйте отправку и приёмку.']);
            }
            if ($current->isDirty(['warehouse_id', 'status', 'firmware_version_id', 'hub_model_id'])) {
                KitDelivery::ensureFree($current->id);
            }
            if ($current->isDirty('firmware_version_id') && ! $current->firmware_version_id && in_array($current->status, ['ready', 'active'], true)) {
                throw ValidationException::withMessages(['firmware_version_id' => 'Укажите версию прошивки.']);
            }
            if ($current->isDirty('firmware_version_id') && in_array($previous, ['ready', 'active'], true)) {
                if (! $current->warehouse_id) {
                    throw ValidationException::withMessages(['warehouse_id' => 'Для перепроверки верните хаб на склад.']);
                }
                $current->status = 'assembly';
                $current->inspection = null;
            }
            if ($current->isDirty('hub_model_id') && $current->parts()->exists()) {
                throw ValidationException::withMessages(['hub_model_id' => 'Перед сменой модели снимите установленные комплектующие.']);
            }
            $current->checkReadiness();
            if ($current->status === 'ready' && ($previous !== 'ready' || ! $current->inspection)) {
                $current->inspection = ['Версия' => $current->firmware_version_id, 'Сотрудник' => $request->user()->login,
                    'Проверен' => now('Europe/Moscow')->toDateTimeString(),
                    'Состав' => $current->parts()->get()->map(fn ($part) => DeviceInstance::number($part->id))->all()];
                ProHistory::record($current, 'Проверка готовности', $current->inspection);
            }
            if ($current->status === 'active' && ! $current->inspection && $previous !== 'active') {
                throw ValidationException::withMessages(['status' => 'Сначала подтвердите готовность с текущей прошивкой.']);
            }
            if (in_array($current->status, ['assembly', 'retired'], true)) {
                $current->inspection = null;
            }
            $current->save();
            if ($current->wasChanged('warehouse_id')) {
                $current->syncParts();
            }
        }, 3);

        return redirect()->route('pro.hubs.show', $hub)->with('status', 'Хаб сохранён.');
    }

    public function addPart(Request $request, Hub $hub)
    {
        $data = $request->validate([
            'hub_model_slot_id' => ['required', 'integer'],
            'device_instance_id' => ['required', 'integer', 'exists:device_instances,id'],
        ]);
        DB::transaction(function () use ($hub, $data) {
            $hub = Hub::lockForUpdate()->findOrFail($hub->id);
            if ($hub->status === 'retired') {
                throw ValidationException::withMessages(['status' => 'В списанный хаб нельзя устанавливать комплектующие.']);
            }
            $model = $hub->hubModel()->lockForUpdate()->first();
            $slot = $model?->slots()->find($data['hub_model_slot_id']);
            if (! $slot || $hub->parts()->wherePivot('hub_model_slot_id', $slot->id)->exists()) {
                throw ValidationException::withMessages(['hub_model_slot_id' => 'Выберите свободную позицию этой модели хаба.']);
            }
            $part = DeviceInstance::lockForUpdate()->findOrFail($data['device_instance_id']);
            if (! in_array($part->device_model_id, $slot->allowedIds(), true) || $part->status !== 'stored' || $part->hubs()->exists()) {
                throw ValidationException::withMessages(['device_instance_id' => 'Выберите свободный складской экземпляр указанной модели.']);
            }
            if (! $hub->warehouse_id || $part->warehouse_id !== $hub->warehouse_id) {
                throw ValidationException::withMessages(['device_instance_id' => 'Хаб и деталь должны находиться на одном складе.']);
            }
            KitDelivery::ensureFree($hub->id);
            $part->checkStock($hub->warehouse_id);
            $part->moveWithHub($hub);
            ProHistory::record($hub, 'Установка детали', ['Номер' => DeviceInstance::number($part->id), 'Позиция' => $slot->id]);
            ProHistory::record($part, 'Установка в хаб', ['Хаб' => $hub->id]);
            $hub->parts()->attach($part->id, ['hub_model_slot_id' => $slot->id]);
        }, 3);

        return to_route('pro.hubs.show', $hub)->with('status', 'Комплектующее установлено.');
    }

    public function removePart(Hub $hub, DeviceInstance $instance)
    {
        request()->validate(['reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($hub, $instance) {
            $current = Hub::lockForUpdate()->findOrFail($hub->id);
            KitDelivery::ensureFree($current->id);
            if (! $current->warehouse_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Перед демонтажом примите хаб на склад.']);
            }
            $part = DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            if (! $current->parts()->detach($instance->id)) {
                return;
            }
            $part->moveWithHub($current, true);
            $details = ['Номер' => DeviceInstance::number($part->id), 'Хаб' => $current->id, 'Причина' => request()->input('reason')];
            ProHistory::record($current, 'Снятие детали', $details);
            ProHistory::record($part, 'Снятие детали', $details);
            if (in_array($current->status, ['ready', 'active'], true)) {
                $current->inspection = null;
                $current->update(['status' => 'assembly']);
            }
        }, 3);

        return to_route('pro.hubs.show', $hub)->with('status', 'Комплектующее снято.');
    }

    private function card(Hub $hub, $kits = null, $available = null)
    {
        return view('pro.hubs.card', [
            'hub' => $hub,
            'warehouses' => Warehouse::choices(request()->user()),
            'kits' => $kits,
            'available' => $available,
            'hubModels' => HubModel::orderBy('title')->get(),
            'firmwareVersions' => HubFirmwareVersion::orderBy('title')->get(),
        ]);
    }

    private function fields(Request $request, ?Hub $hub = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in($hub ? array_keys(Hub::STATUSES) : ['assembly'])],
            'serial' => ['nullable', 'string', 'max:255', Rule::unique('hubs')->ignore($hub?->id)],
            'warehouse_id' => Warehouse::visibleTo($request->user()) ? ['nullable', 'integer', 'exists:warehouses,id'] : ['missing'],
            'hub_model_id' => ['nullable', 'integer', 'exists:hub_models,id'],
            'firmware_version_id' => ['nullable', 'integer', 'exists:hub_firmware_versions,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
