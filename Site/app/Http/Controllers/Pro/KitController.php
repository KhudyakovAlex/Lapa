<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\Kit;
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
            ->whereNotIn('id', DB::table('kit_device_instances')->select('device_instance_id'))
            ->orderBy('id')->get(['id', 'device_model_id']) : collect();
        $hubs = $canEdit ? $this->hubs() : collect();

        return view('pro.kits.card', compact('kit', 'available', 'hubs'));
    }

    public function store(Request $request)
    {
        $kit = Kit::create($this->fields($request));

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Комплект добавлен.');
    }

    public function update(Request $request, Kit $kit)
    {
        $kit->update($this->fields($request));

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Комплект сохранён.');
    }

    public function addInstance(Request $request, Kit $kit)
    {
        $validated = $request->validate(['device_instance_id' => ['required', 'integer', 'exists:device_instances,id']]);
        $id = (int) $validated['device_instance_id'];

        DB::transaction(function () use ($kit, $id) {
            $unit = DeviceInstance::lockForUpdate()->findOrFail($id);
            if ($unit->model->category->hub_part_key) {
                throw ValidationException::withMessages(['device_instance_id' => 'Комплектующие добавляются в карточке хаба.']);
            }
            $currentKit = DB::table('kit_device_instances')->where('device_instance_id', $id)->value('kit_id');

            if ($currentKit !== null && (int) $currentKit !== $kit->id) {
                throw ValidationException::withMessages(['device_instance_id' => 'Экземпляр уже входит в другой комплект.']);
            }
            if ($currentKit === null) {
                $kit->instances()->attach($id);
            }
        }, 3);

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Экземпляр добавлен в комплект.');
    }

    public function removeInstance(Kit $kit, DeviceInstance $instance)
    {
        DB::transaction(function () use ($kit, $instance) {
            DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            $kit->instances()->detach($instance->id);
        }, 3);

        return redirect()->route('pro.kits.show', $kit)->with('status', 'Экземпляр исключён из комплекта.');
    }

    private function fields(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'hub_id' => ['required', 'integer', 'exists:hubs,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function hubs()
    {
        return Hub::orderBy('title')->orderBy('id')->get(['id', 'title']);
    }
}
