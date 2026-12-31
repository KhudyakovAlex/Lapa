<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['title', 'address', 'address_details', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return ['address_details' => 'array'];
    }

    public function hubs(): HasMany
    {
        return $this->hasMany(Hub::class);
    }

    public function instances(): HasMany
    {
        return $this->hasMany(DeviceInstance::class);
    }

    public static function visibleTo(User $user): bool
    {
        return $user->hasPanel('warehouses') && $user->hasPermission('warehouses', 'read');
    }

    public static function choices(User $user)
    {
        return self::visibleTo($user) ? self::orderBy('title')->get(['id', 'title']) : null;
    }
}
