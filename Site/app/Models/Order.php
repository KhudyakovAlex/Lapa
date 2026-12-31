<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    public const KINDS = ['service' => 'Услуга', 'kit' => 'Комплект'];

    public const PATHS = [
        'turnkey' => 'Под ключ',
        'ready' => 'Готовый комплект',
        'installation' => 'Комплект с электромонтажом',
        'self' => 'Самостоятельная настройка',
    ];

    public const STATUSES = [
        'new' => 'Новый',
        'in_progress' => 'В работе',
        'completed' => 'Выполнен',
        'cancelled' => 'Отменён',
    ];

    protected $fillable = [
        'kind', 'customer_path', 'required_type', 'employee_id', 'status', 'phone',
        'address', 'address_details', 'latitude', 'longitude', 'delivery_address', 'description',
    ];

    protected function casts(): array
    {
        return ['address_details' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public static function visibleTo(User $user): bool
    {
        return $user->hasPanel('orders') && $user->hasPermission('orders', 'read');
    }

    public static function accessibleTo(User $user): Builder
    {
        return $user->hasPermission('orders', 'all')
            ? static::query()
            : static::whereHas('employee', fn ($query) => $query->where('user_id', $user->id));
    }

    public function nextStatus(): ?string
    {
        return match ($this->status) {
            'new' => 'in_progress',
            'in_progress' => 'completed',
            default => null,
        };
    }

    public function phoneLink(): string
    {
        return 'tel:'.preg_replace('/[^\d+]/', '', $this->phone);
    }
}
