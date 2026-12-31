<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\DeviceIssue;
use App\Models\DeviceModel;
use App\Models\MarketplacePurchase;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DeviceInstanceController extends Controller
{
    private function today(): string
    {
        return now('Europe/Moscow')->toDateString();
    }

    public function index(Request $request)
    {
        $instances = DeviceInstance::with(['model:id,title,archived_at,category_id', 'model.category:id,title,hub_part_key', 'hubs:id,title'])
            ->withCount(['issues as open_issues' => fn ($q) => $q->where('status', '!=', 'resolved')])
            ->with(['firstReceipt', 'warehouse:id,title'])
            ->latest('id')->get();
        $disk = Storage::disk('local');
        $photoUrls = $instances->filter(fn ($item) => $item->photo && $disk->exists($item->photo))
            ->mapWithKeys(fn ($item) => [$item->id => route('pro.instances.photo', $item)]);

        return view('pro.instances.index', [
            'instances' => $instances,
            'warehouses' => Warehouse::choices($request->user()),
            'photoUrls' => $photoUrls,
            'models' => DeviceModel::orderBy('title')->get(['id', 'title', 'archived_at']),
            'selected' => $request->integer('model'),
        ]);
    }

    public function create(Request $request)
    {
        return view('pro.instances.card', [
            'instance' => new DeviceInstance(['status' => 'ordered']),
            'warehouses' => Warehouse::choices($request->user()),
            'models' => DeviceModel::orderBy('title')->get(['id', 'title', 'protocol', 'archived_at']),
            'selected' => $request->integer('model'),
            'today' => $this->today(),
        ]);
    }

    public function show(Request $request, DeviceInstance $instance)
    {
        $user = $request->user();
        $purchase = null;
        if ($instance->marketplace_purchase_id && app()->environment('local', 'testing')
            && $user->hasPanel('marketplaces') && $user->hasPermission('marketplaces', 'read')
            && $user->hasPermission('catalog', 'read')) {
            $purchase = MarketplacePurchase::where('user_id', $user->id)->find($instance->marketplace_purchase_id);
        }

        $instance->load(['model.category', 'events.warehouse:id,title', 'firstReceipt', 'hubs:id,title']);

        return response()->view('pro.instances.card', [
            'purchase' => $purchase,
            'instance' => $instance,
            'warehouses' => Warehouse::choices($user),
            'photoId' => $instance->photoSource(),
            'today' => $this->today(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function fields(Request $request, ?DeviceInstance $instance = null): array
    {
        $quantity = $request->integer('quantity', 1);
        $ieee = preg_replace('/[:\s-]/', '', strtoupper($request->string('ieee')->toString()));
        if ($request->has('ieee')) {
            $request->merge(['ieee' => $ieee === '' ? null : $ieee]);
        }
        if ($request->filled('unit_cost')) {
            $request->merge(['unit_cost' => str_replace(',', '.', $request->string('unit_cost')->toString())]);
        }
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(DeviceInstance::STAGES))],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            'supplier' => ['nullable', 'string', 'max:255'],
            'purchase_order' => ['nullable', 'string', 'max:255'],
            'unit_cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'warehouse_id' => Warehouse::visibleTo($request->user()) ? ['nullable', 'integer', 'exists:warehouses,id'] : ['missing'],
            'location' => ['nullable', 'string', 'max:255'],
            'tracking' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'serial' => ['nullable', Rule::prohibitedIf($quantity > 1), 'string', 'max:255'],
            'ieee' => ['nullable', Rule::prohibitedIf($quantity > 1), 'regex:/^[A-F0-9]{16}$/D',
                Rule::unique('device_instances')->ignore($instance?->id)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        unset($data['photo'], $data['occurred_on']);

        return $data;
    }

    private function withPhoto(Request $request, callable $save)
    {
        $path = $request->file('photo')?->store('instances', 'local');
        abort_if($path === false, 500, 'Не удалось сохранить фото.');
        try {
            return DB::transaction(fn () => $save($path));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'device_model_id' => ['required', 'integer', 'exists:device_models,id'],
            'quantity' => ['required', 'integer', 'between:1,500'],
        ]);
        $fields = $this->fields($request);
        if (! in_array($fields['status'], DeviceInstance::STORAGE_STAGES, true)) {
            unset($fields['warehouse_id']);
        }
        $count = $request->integer('quantity');
        $first = $this->withPhoto($request, function ($photo) use ($request, $fields, $count) {
            $model = DeviceModel::lockForUpdate()->findOrFail($request->integer('device_model_id'));
            $model->archiveIfUnlisted();
            for ($i = 0; $i < $count; $i++) {
                $item = $model->instances()->create($fields + ['photo' => $i === 0 ? $photo : null]);
                $item->recordEvent($request->user()->login, $request->input('occurred_on'));
                $first ??= $item;
            }

            return $first;
        });

        return to_route('pro.instances.show', $first)->with('status', 'Создано экземпляров — '.$count.'.');
    }

    public function update(Request $request, DeviceInstance $instance)
    {
        $request->validate(['revision' => ['required', 'integer']]);
        $fields = $this->fields($request, $instance);
        $this->withPhoto($request, function ($photo) use ($request, $fields, $instance) {
            $item = DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            $previous = $item->photo;
            if ($photo || $request->boolean('reset_photo')) {
                $item->photo = $photo;
            }
            $item->saveRevision($fields, $request->integer('revision'), $request->user()->login, $request->input('occurred_on'));
            if ($previous && $previous !== $item->photo) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($previous));
            }
        });

        return to_route('pro.instances.show', $instance)->with('status', 'Экземпляр сохранён.');
    }

    public function photo(DeviceInstance $instance)
    {
        abort_unless($instance->photo && Storage::disk('local')->exists($instance->photo), 404);

        return Storage::disk('local')->response($instance->photo, null, ['Cache-Control' => 'private, no-store']);
    }

    public function issues(DeviceInstance $instance)
    {
        return view('pro.instances.issues', [
            'instance' => $instance->load(['model', 'issues']),
            'today' => $this->today(),
        ]);
    }

    public function saveIssue(Request $request, DeviceInstance $instance, ?int $issue = null)
    {
        $entry = $issue !== null ? $instance->issues()->findOrFail($issue) : $instance->issues()->make();
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(DeviceInstance::STAGES))],
            'kind' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:5000'],
            'detected_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            'status' => ['required', Rule::in(array_keys(DeviceIssue::STATES))],
            'solution' => ['required_if:status,resolved', 'nullable', 'string', 'max:5000'],
        ]);
        $data['resolved_on'] = $data['status'] === 'resolved' ? ($entry->resolved_on ?? $this->today()) : null;
        $entry->fill($data)->save();

        return to_route('pro.instances.issues', $instance)->with('status', 'Проблема сохранена.');
    }
}
