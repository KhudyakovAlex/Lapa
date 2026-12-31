<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\HubModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HubModelController extends Controller
{
    public function index()
    {
        return view('pro.hub-models.index', [
            'models' => HubModel::withCount('slots')->orderBy('title')->get(),
        ]);
    }

    public function create()
    {
        return $this->show(new HubModel);
    }

    public function show(HubModel $hubModel)
    {
        $hubModel->load('slots.partModel');
        $types = CatalogCategory::where('hub_part_key', '!=', 'root')->with('models')
            ->orderBy('sort_order')->orderBy('id')->get();
        $selected = $hubModel->slots->pluck('partModel')->groupBy('category_id')
            ->map(fn ($parts) => $parts->pluck('id')->all());

        return view('pro.hub-models.card', compact('hubModel', 'types', 'selected'));
    }

    public function store(Request $request)
    {
        return $this->save($request, new HubModel);
    }

    public function update(Request $request, HubModel $hubModel)
    {
        return $this->save($request, $hubModel);
    }

    private function save(Request $request, HubModel $hubModel)
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:255', Rule::unique('hub_models')->ignore($hubModel->id)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'parts' => ['present', 'array'],
            'parts.*' => ['array', 'list'],
            'parts.*.*' => ['nullable', 'integer', 'min:1'],
        ], ['title.unique' => 'Модель хаба с таким названием уже есть.']);

        $hubModel = DB::transaction(function () use ($fields, $hubModel) {
            $model = $hubModel->exists ? HubModel::lockForUpdate()->findOrFail($hubModel->id) : new HubModel;
            $parts = collect($fields['parts'])->flatten()->filter()->map(fn ($id) => (int) $id);
            $models = DeviceModel::whereKey($parts->all())->whereHas('category', fn ($q) => $q->where('hub_part_key', '!=', 'root'))
                ->lockForUpdate()->pluck('category_id', 'id');
            foreach ($fields['parts'] as $type => $choices) {
                foreach (array_filter($choices) as $id) {
                    if ($models->get($id) !== $type) {
                        throw ValidationException::withMessages(['parts' => 'Выберите модель комплектующего соответствующего типа.']);
                    }
                }
            }

            $model->fill(['title' => $fields['title'], 'notes' => $fields['notes'] ?? null])->save();
            $this->syncSlots($model, $parts->countBy()->all());

            return $model;
        }, 3);

        return to_route('pro.hub-models.show', $hubModel)->with('status', 'Модель хаба сохранена.');
    }

    private function syncSlots(HubModel $model, array $remaining): void
    {
        $slots = $model->slots()->get();
        $occupied = DB::table('hub_device_instances')->whereIn('hub_model_slot_id', $slots->modelKeys())
            ->pluck('hub_model_slot_id')->flip();

        // Если одинаковых деталей стало меньше, сохраняем прежде всего занятые позиции.
        foreach ($slots->sortByDesc(fn ($slot) => $occupied->has($slot->id)) as $slot) {
            $id = $slot->device_model_id;
            if (! empty($remaining[$id])) {
                $remaining[$id]--;
            } elseif ($occupied->has($slot->id)) {
                throw ValidationException::withMessages(['parts' => 'Сначала снимите заменяемые детали с хабов или создайте другую модель.']);
            } else {
                $slot->delete();
            }
        }
        if (array_sum($remaining) && $model->hubs()->whereIn('status', ['ready', 'active'])->exists()) {
            throw ValidationException::withMessages(['parts' => 'Есть готовые или работающие хабы. Для расширенного состава создайте другую модель или верните эти хабы в сборку.']);
        }
        foreach ($remaining as $id => $count) {
            for ($i = 0; $i < $count; $i++) {
                $model->slots()->create(['device_model_id' => $id]);
            }
        }
    }
}
