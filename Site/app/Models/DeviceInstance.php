<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceInstance extends Model
{
    public const STAGES = [
        'mounted' => 'В хабе', 'transfer' => 'В пути между складами',
        'ordered' => 'Заказан', 'incoming' => 'В пути на склад', 'stored' => 'На складе',
        'setup' => 'На настройке', 'ready' => 'Готов к отправке', 'shipped' => 'Отправлен клиенту',
        'active' => 'В эксплуатации', 'returned' => 'Возвращён', 'retired' => 'Списан',
        'cancelled' => 'Отменён', 'supplier_return' => 'Возвращён поставщику',
    ];

    protected $fillable = ['status', 'serial', 'ieee', 'supplier', 'purchase_order', 'unit_cost',
        'warehouse_id', 'location', 'tracking', 'notes', 'photo'];

    public const STORAGE_STAGES = ['stored', 'setup', 'ready', 'returned'];

    protected static function booted(): void
    {
        static::saving(function (self $instance) {
            if ($instance->status === 'stored' && ! $instance->warehouse_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Для этапа «На складе» выберите склад.']);
            }
        });
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public static function number(int $id): string
    {
        return sprintf('LAPA-%08d', $id);
    }

    public function blockingIssues(): HasMany
    {
        return $this->issues()->where('blocking', true)->where('status', '!=', 'resolved');
    }

    public function checkStock(?int $warehouse): void
    {
        if (! $warehouse || $this->warehouse_id !== $warehouse || $this->status !== 'stored' || $this->destination_id || $this->blockingIssues()->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['device_instance_id' => 'Нужен доступный экземпляр на складе хаба без блокирующих проблем.']);
        }
    }

    public function moveWithHub(Hub $hub, bool $detach = false): void
    {
        $this->warehouse_id = $hub->warehouse_id;
        $this->status = $detach ? 'stored' : 'mounted';
        $this->location = null;
        $this->tracking = null;
        $this->revision++;
        $this->save();
        $this->recordEvent(auth()->user()->login, now('Europe/Moscow')->toDateString());
    }

    public function availableStages(): array
    {
        $stages = array_diff_key(self::STAGES, array_flip(['mounted', 'transfer']));
        if (! $this->exists) {
            return $stages;
        }
        if ($this->awaiting_return || in_array($this->status, ['shipped', 'active'], true)) {
            return array_intersect_key($stages, array_flip(['shipped', 'active', 'returned']));
        }
        if (in_array($this->status, ['mounted', 'transfer', 'retired', 'cancelled', 'supplier_return'], true)) {
            return [$this->status => self::STAGES[$this->status]];
        }
        if (! $this->marketplace_purchase_id) {
            return $stages;
        }

        $allowed = match ($this->status) {
            'ordered', 'incoming' => [$this->status, 'incoming', 'stored', 'cancelled'],
            'cancelled', 'supplier_return', 'retired' => [$this->status],
            default => ['stored', 'setup', 'ready', 'shipped', 'active', 'returned', 'retired', 'supplier_return'],
        };

        return array_intersect_key(self::STAGES, array_flip($allowed));
    }

    public function recordEvent(string $actor, string $date): void
    {
        $this->events()->create($this->only(['status', 'warehouse_id', 'location', 'tracking']) + [
            'actor' => $actor, 'occurred_on' => $date,
        ]);
    }

    // Вызывается под блокировкой строки как из карточки, так и при групповой приёмке.
    public function saveRevision(array $fields, int $revision, string $actor, string $date, bool $delivery = false): void
    {
        if ($this->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'Карточка изменилась. Откройте её заново.']);
        }
        if ($fields['status'] !== $this->status && $this->hubs()->exists()) {
            throw ValidationException::withMessages(['status' => 'Перед сменой этапа снимите комплектующее с хаба.']);
        }
        if (! isset($this->availableStages()[$fields['status']])) {
            throw ValidationException::withMessages(['status' => 'Недоступный переход для '.self::number($this->id).'.']);
        }
        if ($this->marketplace_purchase_id) {
            unset($fields['unit_cost'], $fields['supplier'], $fields['purchase_order']);
        }
        $previous = $this->status;
        if ($this->status === 'mounted') {
            unset($fields['location'], $fields['tracking']);
        }
        $this->fill($fields);
        if (! $delivery && $this->isDirty(['status', 'warehouse_id'])) {
            if ($this->destination_id || ($this->isDirty('warehouse_id') && $this->getOriginal('warehouse_id') && $this->warehouse_id)) {
                throw ValidationException::withMessages(['warehouse_id' => 'Используйте отправку и приёмку между складами.']);
            }
            if (DB::table('kit_device_instances')->where('device_instance_id', $this->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['status' => 'Сначала исключите устройство из комплекта или оформите возврат комплекта.']);
            }
            if (in_array($this->status, ['shipped', 'active', 'ready'], true) && $this->blockingIssues()->exists()) {
                throw ValidationException::withMessages(['status' => 'Сначала устраните блокирующую проблему.']);
            }
        }
        if ($previous !== $this->status && in_array($this->status, ['active', 'shipped', 'returned'], true)) {
            $this->awaiting_return = $this->status !== 'returned';
        }
        if ($this->status !== 'mounted' && ! in_array($this->status, self::STORAGE_STAGES, true)) {
            $this->warehouse_id = null;
        }
        if ($this->isDirty('warehouse_id')) {
            $hub = $this->hubs()->first();
            if ($hub && (string) $hub->warehouse_id !== (string) $this->warehouse_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Установленная деталь перемещается вместе с хабом.']);
            }
        }
        $transition = $this->isDirty(['status', 'warehouse_id', 'location', 'tracking']);
        if ($transition && $date < $this->events()->value('occurred_on')) {
            throw ValidationException::withMessages(['occurred_on' => 'Дата раньше предыдущего события.']);
        }
        $this->revision++;
        $this->save();
        if ($transition) {
            $this->recordEvent($actor, $date);
        }
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function hubs(): BelongsToMany
    {
        return $this->belongsToMany(Hub::class, 'hub_device_instances');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeviceInstanceEvent::class)->latest('id');
    }

    public function firstReceipt(): HasOne
    {
        return $this->hasOne(DeviceInstanceEvent::class)->ofMany(
            ['occurred_on' => 'min', 'id' => 'min'],
            fn ($query) => $query->where('status', 'stored')
        );
    }

    public function issues(): HasMany
    {
        return $this->hasMany(DeviceIssue::class)->latest('id');
    }

    public function photoSource(): ?int
    {
        return $this->photo ? $this->id : self::where('device_model_id', $this->device_model_id)
            ->where('id', '<', $this->id)->whereNotNull('photo')->max('id');
    }
}
