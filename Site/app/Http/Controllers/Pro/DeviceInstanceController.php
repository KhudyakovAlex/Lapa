<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceInstance;
use App\Models\DeviceIssue;
use App\Models\DeviceModel;
use App\Models\MarketplacePurchase;
use App\Models\Warehouse;
use App\Services\ProHistory;
use App\Services\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceInstanceController extends Controller
{
    private function today(): string
    {
        return now('Europe/Moscow')->toDateString();
    }

    public function index(Request $request)
    {
        $instances = DeviceInstance::select([
            'id', 'device_model_id', 'status', 'warehouse_id', 'photo', 'serial', 'ieee',
            'tracking', 'supplier', 'location', 'purchase_order', 'unit_cost',
        ])->with(['hubs:id,title', 'firstReceipt:id,device_instance_id,occurred_on,created_at'])
            ->withCount(['issues as open_issues' => fn ($q) => $q->where('status', '!=', 'resolved')])
            ->latest('id')->get();
        // Используем одни и те же справочники для строк и фильтров.
        $models = DeviceModel::with('category:id,title,hub_part_key')
            ->orderBy('title')->get(['id', 'category_id', 'title', 'archived_at'])->keyBy('id');
        $warehouses = Warehouse::choices($request->user())?->keyBy('id');
        foreach ($instances as $item) {
            $item->setRelation('model', $models->get($item->device_model_id));
            $item->setRelation('warehouse', $warehouses?->get($item->warehouse_id));
        }
        $disk = Storage::disk('local');
        $photoUrls = $instances->filter(fn ($item) => $item->photo && $disk->exists($item->photo))
            ->mapWithKeys(fn ($item) => [$item->id => route('pro.instances.photo', $item)]);

        return view($request->header('X-Pro-Panel') === 'mobile' ? 'pro.mobile.stock' : 'pro.instances.index', [
            'instances' => $instances,
            'warehouses' => $warehouses,
            'photoUrls' => $photoUrls,
            'models' => $models,
            'selected' => $request->integer('model'),
        ]);
    }

    public function create(Request $request)
    {
        return view('pro.instances.card', [
            'instance' => new DeviceInstance(['status' => 'ordered']),
            'warehouses' => Warehouse::choices($request->user()),
            'models' => DeviceModel::with('protocolEntry:code,title')->orderBy('title')->get(['id', 'title', 'protocol', 'archived_at']),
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
        ], [
            'ieee.regex' => 'Укажите 16 шестнадцатеричных цифр IEEE-адреса.',
            'ieee.unique' => 'Экземпляр с таким IEEE-адресом уже есть.',
            'photo.max' => 'Размер фото не должен превышать 4 МБ.',
            'photo.image' => 'Выберите изображение JPG, PNG или WebP.',
            'photo.mimes' => 'Для фото подходят JPG, PNG и WebP.',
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
            'batch_token' => ['required', 'uuid'],
            'device_model_id' => ['required', 'integer', 'exists:device_models,id'],
            'quantity' => ['required', 'integer', 'between:1,500'],
        ]);
        if (in_array($request->input('status'), ['mounted', 'transfer'], true)) {
            throw ValidationException::withMessages(['status' => 'Этап назначается только операцией перемещения или сборки.']);
        }
        $fields = $this->fields($request);
        if (! in_array($fields['status'], DeviceInstance::STORAGE_STAGES, true)) {
            unset($fields['warehouse_id']);
        }
        $count = $request->integer('quantity');
        $replayed = false;
        $first = $this->withPhoto($request, function ($photo) use ($request, $fields, $count, &$replayed) {
            $model = DeviceModel::lockForUpdate()->findOrFail($request->integer('device_model_id'));
            $previous = DeviceInstance::where('batch_token', $request->input('batch_token'))->lockForUpdate()->first();
            if ($previous) {
                if ($previous->batch_actor !== $request->user()->login || $previous->device_model_id !== $model->id) {
                    throw ValidationException::withMessages(['batch_token' => 'Откройте новую форму партии.']);
                }
                if ($photo) {
                    Storage::disk('local')->delete($photo);
                }
                $replayed = true;

                return $previous;
            }
            $model->archiveIfUnlisted();
            for ($i = 0; $i < $count; $i++) {
                $item = $model->instances()->create($fields + ['photo' => $i === 0 ? $photo : null]);
                if ($i === 0) {
                    $item->batch_token = $request->input('batch_token');
                    $item->batch_actor = $request->user()->login;
                    $item->save();
                }
                $item->recordEvent($request->user()->login, $request->input('occurred_on'));
                $first ??= $item;
            }

            return $first;
        });

        return to_route('pro.instances.show', $first)->with('status', $replayed ? 'Эта партия уже создана.' : 'Создано экземпляров — '.$count.'.');
    }

    public function update(Request $request, DeviceInstance $instance)
    {
        if ($request->has('movement')) {
            abort_unless(Warehouse::visibleTo($request->user()), 403);
            StockTransfer::move($request, $instance);

            return back()->with('status', 'Перемещение зарегистрировано.');
        }
        $request->validate(['revision' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:1000']]);
        if ($request->boolean('restore')) {
            $request->validate(['reason' => ['required', 'string', 'max:1000'], 'warehouse_id' => ['required', 'integer', 'exists:warehouses,id']]);
            abort_unless(Warehouse::visibleTo($request->user()), 403);
            DB::transaction(function () use ($instance, $request) {
                $item = DeviceInstance::lockForUpdate()->findOrFail($instance->id);
                if ($item->status !== 'retired' || $item->revision !== $request->integer('revision')) {
                    throw ValidationException::withMessages(['revision' => 'Проверьте этап и версию экземпляра.']);
                }
                $item->warehouse_id = $request->integer('warehouse_id');
                $item->status = 'stored';
                $item->revision++;
                $item->save();
                $item->recordEvent($request->user()->login, $this->today());
                ProHistory::record($item, 'Исправление списания', ['Причина' => $request->input('reason')]);
            });

            return back()->with('status', 'Списание исправлено.');
        }
        $fields = $this->fields($request, $instance);
        $this->withPhoto($request, function ($photo) use ($request, $fields, $instance) {
            $item = DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            $previous = $item->photo;
            if ($photo || $request->boolean('reset_photo')) {
                $item->photo = $photo;
            }
            $changes = [];
            if (! $item->marketplace_purchase_id) {
                foreach (['supplier' => 'Поставщик', 'unit_cost' => 'Цена', 'purchase_order' => 'Заказ поставщика'] as $name => $title) {
                    if (array_key_exists($name, $fields) && $fields[$name] != $item->$name) {
                        $changes[$title] = ($item->$name ?? '—').' → '.($fields[$name] ?? '—');
                    }
                }
            }
            if ($changes) {
                $request->validate(['reason' => ['required', 'string', 'max:1000']]);
                ProHistory::record($item, 'Изменение закупки', $changes + ['Причина' => $request->input('reason')]);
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
        $instance->load(['model', 'issues']);

        return view('pro.instances.issues', [
            'instance' => $instance,
            'histories' => $instance->issues->isEmpty() ? collect() : ProHistory::grouped(new DeviceIssue, $instance->issues->modelKeys()),
            'today' => $this->today(),
        ]);
    }

    public function saveIssue(Request $request, DeviceInstance $instance, ?int $issue = null)
    {
        $request->validate(['blocking' => ['sometimes', 'boolean']]);
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(DeviceInstance::STAGES))],
            'kind' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:5000'],
            'detected_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            'status' => ['required', Rule::in(array_keys(DeviceIssue::STATES))],
            'solution' => ['required_if:status,resolved', 'nullable', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($instance, $issue, $request, $data) {
            $instance = DeviceInstance::lockForUpdate()->findOrFail($instance->id);
            $entry = $issue !== null ? $instance->issues()->lockForUpdate()->findOrFail($issue) : $instance->issues()->make();
            if ($entry->exists && $entry->revision !== $request->integer('revision')) {
                throw ValidationException::withMessages(['revision' => 'Проблема уже изменена. Откройте карточку заново.']);
            }
            if ($entry->exists && ! ProHistory::query($entry)->exists()) {
                ProHistory::record($entry, 'Состояние до начала ведения истории', ['Статус' => DeviceIssue::STATES[$entry->status], 'Решение' => $entry->solution, 'Дата решения' => $entry->resolved_on]);
            }
            $data['resolved_on'] = $data['status'] === 'resolved' ? ($entry->resolved_on ?? $this->today()) : null;
            $entry->revision = ($entry->revision ?? 0) + 1;
            $entry->fill($data + ['blocking' => $request->boolean('blocking')])->save();
            ProHistory::record($entry, DeviceIssue::STATES[$entry->status], ['Описание' => $entry->description, 'Решение' => $entry->solution, 'Блокировка' => $entry->blocking && ! $entry->resolved_on ? 'Да' : 'Нет']);
        });

        return to_route('pro.instances.issues', $instance)->with('status', 'Проблема сохранена.');
    }
}
