<?php

namespace App\Models;

use App\Services\ProAccess;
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

        return $this->exists && $this->access()->allows($this->id, $resourceType, $action, $resource?->id);
    }

    public function hasPanel(string $key, string $module = 'pro', string $action = 'open'): bool
    {
        $access = $this->access();
        $id = $access->panelId($module, $key);

        return $id !== null && ($this->isAdmin() || ($this->exists && $access->allows($this->id, 'ui_panels', $action, $id)));
    }

    private function access(): ProAccess
    {
        return request()->attributes->get(ProAccess::class) ?? new ProAccess;
    }
}
