<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\Kit;
use App\Services\KitDelivery;
use App\Services\ProHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KitController extends Controller
{
    public function index()
    {
        $kits = Kit::with('hub:id,title')->withCount('instances')->orderBy('title')->orderBy('id')->get();

        return view('pro.kits.index', compact('kits'));
    }

    public function create()
    {
        return view('pro.kits.card', ['kit' => new Kit, 'hubs' => $this->hubs()]);
    }

    public function show(Request $request, Kit $kit)
    {
        $canEdit = $request->user()->hasPermission('kits', 'update');
        $kit->load(['hub:id,title', 'instances' => fn ($query) => $query->with('model:id,title')->orderBy('device_instances.id')]);
        $available = $canEdit ? DeviceInstance::query()->with('model:id,title')
            ->whereHas('model.category', fn ($query) => $query->whereNull('hub_part_key'))
            ->where('status', 'stored')->where('warehouse_id', $kit->hub->warehouse_id)->doesntHave('blockingIssues')->doesntHave('hubs')
            ->whereNotIn('id', DB::table('kit_device_instances')->select('device_instance_id'))
            ->orderBy('id')->get(['id', 'device_model_id']) : collect();
        $hubs = $canEdit ? $this->hubs() : collect();

        return view('pro.kits.card', compact('kit', 'available', 'hubs'));
    }

    public function store(Request $request)
    {
        $kit = DB::transaction(function () use ($request) {
            $fields = $this->fields($request);
            $kit = Kit::create($fields);
            ProHistory::record($kit, 'Создание комплекта', ['Хаб' => $kit->hub_id]);

            return $kit;
        });

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Комплект добавлен.');
    }

    public function update(Request $request, Kit $kit)
    {
        DB::transaction(function () use ($kit, $request) {
            $kit = Kit::lockForUpdate()->findOrFail($kit->id);
            KitDelivery::ensureFree($kit->hub_id);
            $fields = $this->fields($request);
            if ($kit->hub_id != $fields['hub_id']) {
                $request->validate(['reason' => ['required', 'string', 'max:500']]);
                $hub = Hub::findOrFail($fields['hub_id']);
                foreach ($kit->instances()->lockForUpdate()->get() as $unit) {
                    $unit->checkStock($hub->warehouse_id);
                }
                ProHistory::record($kit, 'Замена хаба', ['Был' => $kit->hub_id, 'Стал' => $hub->id, 'Причина' => $request->input('reason')]);
            }
            $kit->update($fields);
        }, 3);

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Комплект сохранён.');
    }

    public function addInstance(Request $request, Kit $kit)
    {
        $validated = $request->validate(['device_instance_id' => ['required', 'integer', 'exists:device_instances,id']]);
        $id = (int) $validated['device_instance_id'];

        DB::transaction(function () use ($kit, $id) {
            $kit = Kit::lockForUpdate()->findOrFail($kit->id);
            $hub = $kit->hub()->lockForUpdate()->firstOrFail();
            KitDelivery::ensureFree($hub->id);
            if ($hub->status === 'retired' || $hub->destination_id) {
                throw ValidationException::withMessages(['hub_id' => 'Хаб недоступен.']);
            }
            $unit = DeviceInstance::lockForUpdate()->findOrFail($id);
            $unit->checkStock($hub->warehouse_id);
            if ($unit->model->category->hub_part_key) {
                throw ValidationException::withMessages(['device_instance_id' => 'Комплектующие добавляются в карточке хаба.']);
            }
            $currentKit = DB::table('kit_device_instances')->where('device_instance_id', $id)->value('kit_id');

            if ($currentKit !== null && (int) $currentKit !== $kit->id) {
                throw ValidationException::withMessages(['device_instance_id' => 'Экземпляр уже входит в другой комплект.']);
            }
            if ($currentKit === null) {
                $kit->instances()->attach($id);
                ProHistory::record($kit, 'Добавление устройства', ['Номер' => DeviceInstance::number($id)]);
                ProHistory::record($unit, 'Включение в комплект', ['Комплект' => $kit->id]);
            }
        }, 3);

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Экземпляр добавлен в комплект.');
    }

    public function removeInstance(Kit $kit, DeviceInstance $instance)
    {
        request()->validate(['reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($kit, $instance) {
            $kit = Kit::lockForUpdate()->findOrFail($kit->id);
            KitDelivery::ensureFree($kit->hub_id);
            DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            if ($kit->instances()->detach($instance->id)) {
                $details = ['Номер' => DeviceInstance::number($instance->id), 'Комплект' => $kit->id, 'Причина' => request()->input('reason')];
                ProHistory::record($kit, 'Исключение устройства', $details);
                ProHistory::record($instance, 'Исключение из комплекта', $details);
            }
        }, 3);

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Экземпляр исключён из комплекта.');
    }

    private function fields(Request $request): array
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'hub_id' => ['required', 'integer', 'exists:hubs,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $hub = Hub::lockForUpdate()->findOrFail($fields['hub_id']);
        if ($hub->status === 'retired' || $hub->destination_id) {
            throw ValidationException::withMessages(['hub_id' => 'Хаб недоступен.']);
        }
        KitDelivery::ensureFree($hub->id);

        return $fields;
    }

    private function hubs()
    {
        return Hub::where('status', '!=', 'retired')->whereNull('destination_id')->orderBy('title')->orderBy('id')->get(['id', 'title']);
    }
}
