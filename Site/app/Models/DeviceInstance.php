<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class DeviceInstance extends Model
{
    public const STAGES = [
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

    public function availableStages(): array
    {
        if (! $this->marketplace_purchase_id) {
            return self::STAGES;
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
    public function saveRevision(array $fields, int $revision, string $actor, string $date): void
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
        $this->fill($fields);
        if (! in_array($this->status, self::STORAGE_STAGES, true)) {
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
