<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['login', 'name', 'email', 'password', 'status', 'must_change_password', 'disabled_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const STATUSES = ['invited', 'active', 'blocked', 'disabled'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->login === 'admin';
    }

    public function hasPermission(string $resourceType, string $action, ?Resource $resource = null): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return RolePermission::query()
            ->whereHas('role.users', fn ($q) => $q->whereKey($this->id))
            ->whereHas('resourceType', fn ($q) => $q->where('name', $resourceType))
            ->whereHas('action', fn ($q) => $q->where('name', $action))
            ->where(function ($q) use ($resource) {
                $q->whereNull('resource_id');
                if ($resource) {
                    $q->orWhere('resource_id', $resource->id);
                }
            })
            ->exists();
    }

    public function hasPanel(string $key, string $module = 'pro', string $action = 'open'): bool
    {
        $resource = Resource::query()
            ->whereHas('type', fn ($q) => $q->where('name', 'ui_panels'))
            ->where('origin_module', $module)
            ->where('object_type', 'panel')
            ->where('object_key', $key)
            ->first();

        return $resource !== null && $this->hasPermission('ui_panels', $action, $resource);
    }
}
