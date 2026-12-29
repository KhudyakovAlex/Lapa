<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resource extends Model
{
    public const ORIGIN_KINDS = ['core', 'shared', 'project', 'virtual'];

    protected $fillable = [
        'title',
        'resource_type_id',
        'origin_kind',
        'origin_module',
        'object_type',
        'object_key',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ResourceType::class, 'resource_type_id');
    }
}
