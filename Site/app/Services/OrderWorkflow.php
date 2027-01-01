<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Операции Pro. Права на действие проверяет маршрут, на конкретный заказ исполнителя — запрос под блокировкой.
final class OrderWorkflow
{
    public static function save(?int $id, int $revision, array $fields, ?string $reason, bool $handover): Order
    {
        return DB::transaction(function () use ($id, $revision, $fields, $reason, $handover) {
            // При повторе транзакции после взаимной блокировки нужна свежая модель, в том числе при создании.
            $order = $id === null ? new Order(['status' => 'new']) : self::lock($id, $revision);
            $previous = $order->status;
            $next = $order->nextStatus();
            $before = $order->employee_id;
            $priorVisit = $order->visit_from?->format('d.m.Y H:i').' – '.$order->visit_to?->format('H:i');
            $order->fill($fields);
            if ($order->visit_from && $order->visit_to && $order->visit_to <= $order->visit_from) {
                throw ValidationException::withMessages(['visit_to' => 'Окончание выезда должно быть позже начала.']);
            }

            $closed = in_array($previous, ['completed', 'cancelled'], true);
            $skipped = $previous !== $order->status && $order->status !== $next;
            $rescheduled = $order->getRawOriginal('visit_from') && $order->isDirty(['visit_from', 'visit_to']);
            if (($closed || $skipped || $rescheduled) && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Укажите причину исключения, переноса или изменения закрытого заказа.']);
            }
            self::assignWorker($order, $closed);
            self::saveWithKit($order, $handover);
            ProHistory::record($order, $id === null ? 'Создание заказа' : 'Изменение заказа', [
                'Этап' => Order::STATUSES[$previous].' → '.Order::STATUSES[$order->status],
                'Исполнитель №' => ($before ?? '—').' → '.($order->employee_id ?? '—'),
                'Прежний визит' => $priorVisit === ' – ' ? null : $priorVisit, 'Визит с' => $order->visit_from?->format('d.m.Y H:i'),
                'до' => $order->visit_to?->format('d.m.Y H:i'), 'Причина' => $reason, 'Комплект' => $order->kit_id,
            ]);

            return $order;
        }, 3);
    }

    private static function assignWorker(Order $order, bool $wasClosed): void
    {
        $order->required_type = $order->minimum();
        if ($wasClosed && in_array($order->status, ['completed', 'cancelled'], true)) {
            if ($order->isDirty('employee_id')) {
                throw ValidationException::withMessages(['employee_id' => 'Сначала откройте заказ повторно для переназначения.']);
            }
        } elseif ($order->status === 'cancelled') {
            $order->assigned_user_id = $order->employee?->user_id;
        } else {
            $order->assigned_user_id = null;
            $order->checkWorker();
        }
    }

    public static function advance(User $actor, int $id, int $revision, array $input, bool $handover): void
    {
        DB::transaction(function () use ($actor, $id, $revision, $input, $handover) {
            $order = self::lock($id, $revision, $actor);
            $status = $input['status'] ?? null;
            if ($status === 'attempt' && $order->status === 'in_progress') {
                $data = validator($input, ['reason' => ['required', 'string', 'max:1000']])->validate();
                ProHistory::record($order, 'Неудачный выезд', ['Причина' => $data['reason'], 'Визит' => $order->visit_from?->format('d.m.Y H:i')]);
                $order->visit_from = $order->visit_to = null;
                $order->status = 'new';
                $order->revision++;
                $order->save();

                return;
            }
            $next = $order->nextStatus();
            if (! $next || ! $order->employee_id || $status !== $next) {
                throw ValidationException::withMessages(['status' => 'Проверьте текущий этап заказа.']);
            }
            $order->checkWorker();
            $order->status = $next;
            self::saveWithKit($order, $handover);
            ProHistory::record($order, Order::STATUSES[$next], ['Комплект' => $order->kit_id]);
        });
    }

    public static function receive(int $id, int $revision, int $warehouse): void
    {
        DB::transaction(function () use ($id, $revision, $warehouse) {
            KitDelivery::receive(self::lock($id, $revision), $warehouse);
        }, 3);
    }

    private static function lock(int $id, int $revision, ?User $actor = null): Order
    {
        $query = $actor ? Order::accessibleTo($actor) : Order::query();
        $order = $query->lockForUpdate()->findOrFail($id);
        if ($revision !== $order->revision) {
            throw ValidationException::withMessages(['revision' => 'Заказ изменился. Откройте свежую карточку перед повторным сохранением.']);
        }

        return $order;
    }

    private static function saveWithKit(Order $order, bool $handover): void
    {
        $order->revision = ($order->revision ?? 0) + 1;
        if (! $order->exists) {
            // При выдаче комплекта для записи истории уже нужен номер заказа.
            $order->save();
        }
        KitDelivery::apply($order, $handover);
        $order->save();
    }
}
