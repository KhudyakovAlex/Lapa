<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HubModel extends Model
{
    public $timestamps = false;

    protected $fillable = ['title', 'notes'];

    public function slots(): HasMany
    {
        return $this->hasMany(HubModelSlot::class)->orderBy('id');
    }

    public function hubs(): HasMany
    {
        return $this->hasMany(Hub::class);
    }
}
