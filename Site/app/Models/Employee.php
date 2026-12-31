<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    public const LEVELS = ['courier' => 1, 'electrician' => 2, 'engineer' => 3];

    public const TYPES = [
        'courier' => 'Курьер',
        'electrician' => 'Электрик',
        'engineer' => 'Инженер умного дома',
    ];

    protected $fillable = ['title', 'user_id', 'type', 'address', 'address_details', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return ['address_details' => 'array'];
    }

    public function canExecute(): bool
    {
        return $this->user?->status === 'active' && Order::visibleTo($this->user) && $this->user->hasPermission('orders', 'update');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function visibleTo(User $user): bool
    {
        return $user->hasPanel('employees') && $user->hasPermission('employees', 'read');
    }
}
