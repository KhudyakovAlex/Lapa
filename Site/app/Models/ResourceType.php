<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResourceType extends Model
{
    public const BINDING_KINDS = ['global', 'module'];
    public const OWNER_KINDS = ['platform', 'project'];
    public const RESOURCE_KINDS = ['db_entity', 'ui_panel'];

    protected $fillable = ['name', 'title', 'binding_kind', 'owner_kind', 'resource_kind'];

    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(Action::class);
    }
}
