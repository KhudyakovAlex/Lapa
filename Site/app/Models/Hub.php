<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Hub extends Model
{
    public const STATUSES = [
        'assembly' => 'В сборке',
        'ready' => 'Готов',
        'active' => 'В эксплуатации',
        'retired' => 'Списан',
    ];

    public const STORAGE_STATUSES = ['assembly', 'ready'];

    protected $attributes = ['status' => 'assembly'];

    protected $casts = ['inspection' => 'array'];

    public function syncParts(): void
    {
        foreach ($this->parts()->lockForUpdate()->get() as $part) {
            $part->moveWithHub($this);
        }
    }

    protected $fillable = ['title', 'serial', 'hub_model_id', 'firmware_version_id', 'warehouse_id', 'notes', 'status'];

    protected static function booted(): void
    {
        static::saving(function (self $hub) {
            if (in_array($hub->status, self::STORAGE_STATUSES, true) && ! $hub->warehouse_id && ! $hub->destination_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Для хаба в сборке или готового хаба выберите склад.']);
            }
        });
    }

    public function availableStatuses(): array
    {
        $allowed = match ($this->status) {
            'assembly' => ['assembly', 'ready', 'retired'],
            'retired' => ['retired'],
            default => array_keys(self::STATUSES),
        };

        return array_intersect_key(self::STATUSES, array_flip($allowed));
    }

    // Карточка хаба уже заблокирована. До сохранения защищаем и состав модели.
    public function checkReadiness(): void
    {
        if (! in_array($this->status, ['ready', 'active'], true)) {
            return;
        }
        $model = $this->hubModel()->lockForUpdate()->first();
        $slots = $model?->slots()->with('alternatives')->get();
        if (! $slots || $slots->isEmpty()) {
            throw ValidationException::withMessages(['status' => 'Сначала выберите модель хаба с заданным составом.']);
        }
        $parts = $this->parts()->lockForUpdate()->get()->keyBy('pivot.hub_model_slot_id');
        foreach ($slots as $slot) {
            if (! in_array($parts->get($slot->id)?->device_model_id, $slot->allowedIds(), true)) {
                throw ValidationException::withMessages(['status' => 'Установите все комплектующие по позициям модели хаба.']);
            }
        }
        foreach ($parts as $part) {
            if ($part->blockingIssues()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['status' => 'В хабе есть деталь с блокирующей проблемой.']);
            }
        }
        if (! $this->firmware_version_id) {
            throw ValidationException::withMessages(['firmware_version_id' => 'Для готового или работающего хаба укажите версию прошивки.']);
        }
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function hubModel(): BelongsTo
    {
        return $this->belongsTo(HubModel::class);
    }

    public function firmwareVersion(): BelongsTo
    {
        return $this->belongsTo(HubFirmwareVersion::class);
    }

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(DeviceInstance::class, 'hub_device_instances')->withPivot('hub_model_slot_id');
    }

    public function kits(): HasMany
    {
        return $this->hasMany(Kit::class);
    }
}
