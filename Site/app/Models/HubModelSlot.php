<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class HubModelSlot extends Model
{
    public $timestamps = false;

    protected $fillable = ['device_model_id'];

    public function partModel(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function alternatives(): BelongsToMany
    {
        return $this->belongsToMany(DeviceModel::class, 'hub_slot_alternatives');
    }

    public function allowedIds(): array
    {
        return [$this->device_model_id, ...$this->alternatives->modelKeys()];
    }
}
