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
        $hubModel->load(['slots.partModel', 'slots.alternatives']);
        $types = CatalogCategory::where('hub_part_key', '!=', 'root')->with('models')
            ->orderBy('sort_order')->orderBy('id')->get();
        $selected = $hubModel->slots->groupBy('partModel.category_id');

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
            'alternatives' => ['sometimes', 'array'],
            'alternatives.*' => ['array'],
            'alternatives.*.*' => ['array', 'list'],
            'alternatives.*.*.*' => ['integer', 'min:1'],
        ], ['title.unique' => 'Модель хаба с таким названием уже есть.']);

        $hubModel = DB::transaction(function () use ($fields, $hubModel) {
            $model = $hubModel->exists ? HubModel::lockForUpdate()->findOrFail($hubModel->id) : new HubModel;
            $ids = collect([$fields['parts'], $fields['alternatives'] ?? []])->flatten()->filter()->unique();
            $models = DeviceModel::whereKey($ids->values()->all())->whereHas('category', fn ($q) => $q->where('hub_part_key', '!=', 'root'))
                ->lockForUpdate()->pluck('category_id', 'id');
            $positions = [];
            foreach ($fields['parts'] as $type => $choices) {
                foreach (array_filter($choices) as $index => $id) {
                    $options = array_unique(array_map('intval', [$id, ...($fields['alternatives'][$type][$index] ?? [])]));
                    foreach ($options as $option) {
                        if ($models->get($option) !== $type) {
                            throw ValidationException::withMessages(['parts' => 'Выберите модель комплектующего соответствующего типа.']);
                        }
                    }
                    $positions[(int) $id][] = array_slice($options, 1);
                }
            }

            $model->fill(['title' => $fields['title'], 'notes' => $fields['notes'] ?? null])->save();
            $this->syncSlots($model, $positions);

            return $model;
        }, 3);

        return to_route('pro.hub-models.show', $hubModel)->with('status', 'Модель хаба сохранена.');
    }

    private function syncSlots(HubModel $model, array $remaining): void
    {
        $slots = $model->slots()->with('alternatives')->get();
        $occupied = DB::table('hub_device_instances')
            ->join('device_instances', 'device_instances.id', '=', 'hub_device_instances.device_instance_id')
            ->whereIn('hub_model_slot_id', $slots->modelKeys())->get(['hub_model_slot_id', 'device_model_id'])
            ->groupBy('hub_model_slot_id');

        // Если одинаковых деталей стало меньше, сохраняем прежде всего занятые позиции.
        foreach ($slots->sortByDesc(fn ($slot) => $occupied->has($slot->id)) as $slot) {
            $id = $slot->device_model_id;
            $used = $occupied->get($slot->id, collect())->pluck('device_model_id')->all();
            $variants = collect($remaining[$id] ?? [])
                ->filter(fn ($options) => ! array_diff($used, [$id, ...$options]));
            if ($variants->isNotEmpty()) {
                // При повторе основной детали сначала сохраняем неизменённый набор замен.
                $key = $variants->search(fn ($options) => $slot->alternatives->pluck('id')->diff($options)->isEmpty()
                    && count($options) === $slot->alternatives->count());
                $key = $key === false ? $variants->keys()->first() : $key;
                $slot->alternatives()->sync($remaining[$id][$key]);
                unset($remaining[$id][$key]);
            } elseif ($used) {
                throw ValidationException::withMessages(['parts' => 'Сначала снимите заменяемые детали с хабов или создайте другую модель.']);
            } else {
                $slot->delete();
            }
        }
        if (array_filter($remaining) && $model->hubs()->whereIn('status', ['ready', 'active'])->exists()) {
            throw ValidationException::withMessages(['parts' => 'Есть готовые или работающие хабы. Для расширенного состава создайте другую модель или верните эти хабы в сборку.']);
        }
        foreach ($remaining as $id => $variants) {
            foreach ($variants as $options) {
                $model->slots()->create(['device_model_id' => $id])->alternatives()->sync($options);
            }
        }
    }
}
