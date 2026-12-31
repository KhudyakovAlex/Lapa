<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\HubFirmwareVersion;
use App\Models\HubModel;
use App\Models\Warehouse;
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
            $hub->load(['parts.model.category', 'hubModel.slots.partModel.category']);
            if ($hub->hubModel && $hub->status !== 'retired' && $user->hasPermission('hubs', 'update')) {
                $available = DeviceInstance::where('status', 'stored')
                    ->where('warehouse_id', $hub->warehouse_id)
                    ->whereIn('device_model_id', $hub->hubModel->slots->pluck('device_model_id'))
                    ->doesntHave('hubs')->orderBy('id')->get()->groupBy('device_model_id');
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
        $fields = $this->fields($request, $hub);
        DB::transaction(function () use ($hub, $fields, $request) {
            $current = Hub::lockForUpdate()->findOrFail($hub->id);
            if (isset($fields['status']) && ! isset($current->availableStatuses()[$fields['status']])) {
                $message = $current->status === 'retired'
                    ? 'Списанный хаб нельзя вернуть в работу.'
                    : 'Перед вводом в эксплуатацию проверьте хаб и сохраните состояние «Готов».';
                throw ValidationException::withMessages(['status' => $message]);
            }
            $current->fill($fields);
            if ($current->isDirty('hub_model_id') && $current->parts()->exists()) {
                throw ValidationException::withMessages(['hub_model_id' => 'Перед сменой модели снимите установленные комплектующие.']);
            }
            $current->checkReadiness();
            $current->save();
            if ($current->wasChanged('warehouse_id')) {
                $date = now('Europe/Moscow')->toDateString();
                foreach ($current->parts()->lockForUpdate()->get() as $part) {
                    $part->saveRevision(['warehouse_id' => $current->warehouse_id, 'status' => $part->status],
                        $part->revision, $request->user()->login, $date);
                }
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
            if ($part->device_model_id !== $slot->device_model_id || $part->status !== 'stored' || $part->hubs()->exists()) {
                throw ValidationException::withMessages(['device_instance_id' => 'Выберите свободный складской экземпляр указанной модели.']);
            }
            if (! $hub->warehouse_id || $part->warehouse_id !== $hub->warehouse_id) {
                throw ValidationException::withMessages(['device_instance_id' => 'Хаб и деталь должны находиться на одном складе.']);
            }
            $hub->parts()->attach($part->id, ['hub_model_slot_id' => $slot->id]);
        }, 3);

        return to_route('pro.hubs.show', $hub)->with('status', 'Комплектующее установлено.');
    }

    public function removePart(Hub $hub, DeviceInstance $instance)
    {
        DB::transaction(function () use ($hub, $instance) {
            $current = Hub::lockForUpdate()->findOrFail($hub->id);
            if ($current->parts()->detach($instance->id) && in_array($current->status, ['ready', 'active'], true)) {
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
