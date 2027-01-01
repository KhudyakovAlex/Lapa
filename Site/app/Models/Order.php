<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class Order extends Model
{
    public const KINDS = ['service' => 'Услуга', 'kit' => 'Комплект'];

    public const PATHS = [
        'turnkey' => 'Под ключ',
        'ready' => 'Готовый комплект',
        'installation' => 'Комплект с электромонтажом',
        'self' => 'Самостоятельная настройка',
    ];

    public const WORKS = [
        'delivery' => ['Доставка', 'courier'], 'simple' => ['Простая установка', 'courier'],
        'electrical' => ['Электромонтаж', 'electrician'], 'setup' => ['Настройка хаба и сценариев', 'engineer'],
    ];

    public const DEFAULT_WORKS = [
        'turnkey' => ['delivery', 'electrical', 'setup'], 'installation' => ['delivery', 'electrical'],
        'self' => ['delivery'], 'ready' => ['delivery'],
    ];

    public function minimum(): string
    {
        $works = $this->works ?: self::DEFAULT_WORKS[$this->customer_path];
        $minimum = $this->customer_path === 'installation' ? 'electrician' : 'courier';
        foreach ($works as $work) {
            $type = self::WORKS[$work][1];
            if (Employee::LEVELS[$type] > Employee::LEVELS[$minimum]) {
                $minimum = $type;
            }
        }

        return $minimum;
    }

    public function checkWorker(): void
    {
        if (! $this->employee_id) {
            return;
        }
        $worker = Employee::lockForUpdate()->find($this->employee_id);
        if (! $worker || ! $worker->canExecute() || Employee::LEVELS[$worker->type] < max(Employee::LEVELS[$this->minimum()], Employee::LEVELS[$this->required_type])) {
            throw ValidationException::withMessages(['employee_id' => 'Выберите сотрудника нужного уровня с доступом к просмотру и изменению заказов.']);
        }
        $this->assigned_user_id = $worker->user_id;
    }

    public const STATUSES = [
        'new' => 'Новый',
        'in_progress' => 'В работе',
        'completed' => 'Выполнен',
        'cancelled' => 'Отменён',
    ];

    protected $fillable = [
        'works', 'visit_from', 'visit_to', 'kit_id', 'kind', 'customer_path', 'required_type', 'employee_id', 'status', 'phone',
        'address', 'address_details', 'latitude', 'longitude', 'delivery_address', 'description',
    ];

    protected function casts(): array
    {
        return ['works' => 'array', 'handover' => 'array', 'visit_from' => 'datetime', 'visit_to' => 'datetime', 'address_details' => 'array'];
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
            : static::where('assigned_user_id', $user->id);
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
