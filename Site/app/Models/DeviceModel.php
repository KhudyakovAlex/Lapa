<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeviceModel extends Model
{
    public const PROTOCOLS = [
        'none' => '— ничего —',
        'zigbee' => 'Zigbee',
        'matter_wifi' => 'Matter по Wi-Fi',
    ];

    protected $fillable = ['category_id', 'title', 'description', 'protocol', 'sort_order'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    public function protocolLabel(): string
    {
        return self::PROTOCOLS[$this->protocol] ?? '—';
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DeviceOffer::class)->orderBy('sort_order')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DevicePhoto::class)->orderBy('sort_order')->orderBy('id');
    }
}
