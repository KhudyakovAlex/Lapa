<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Kit extends Model
{
    protected $fillable = ['title', 'hub_id', 'notes'];

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    public function instances(): BelongsToMany
    {
        return $this->belongsToMany(DeviceInstance::class, 'kit_device_instances');
    }
}
