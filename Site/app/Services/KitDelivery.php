<?php

namespace App\Services;

use App\Models\DeviceInstance;
use App\Models\Hub;
use App\Models\Kit;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

class KitDelivery
{
    public static function ensureFree(int $hub): void
    {
        if (Order::where('reserved_hub_id', $hub)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['kit_id' => 'Хаб зарезервирован или передан клиенту. Сначала снимите резерв или оформите возврат.']);
        }
    }

    // Вызывается внутри транзакции заказа, включая выдачу из карточки исполнителя.
    public static function apply(Order $order, bool $confirm): void
    {
        if ($order->handover) {
            if ($order->isDirty(['kit_id', 'kind']) || ($order->isDirty('status') && $order->status !== 'completed')) {
                throw ValidationException::withMessages(['kit_id' => 'Передача уже зарегистрирована. Состав выдачи сохраняется в истории.']);
            }

            return;
        }
        $order->reserved_hub_id = null;
        if ($order->kind !== 'kit') {
            $order->kit_id = null;

            return;
        }
        if ($order->status === 'cancelled') {
            return;
        }
        if (! $order->kit_id) {
            if ($order->status === 'completed' || $confirm) {
                throw ValidationException::withMessages(['kit_id' => 'До выдачи выберите физический комплект.']);
            }

            return;
        }
        $kit = Kit::lockForUpdate()->findOrFail($order->kit_id);
        $hub = Hub::lockForUpdate()->findOrFail($kit->hub_id);
        if ($hub->destination_id || ! $hub->warehouse_id || $hub->status !== 'ready' || ! $hub->inspection
            || Order::where('reserved_hub_id', $hub->id)->when($order->exists, fn ($q) => $q->whereKeyNot($order->id))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['kit_id' => 'Для резерва нужен свободный проверенный хаб в состоянии «Готов».']);
        }
        $order->reserved_hub_id = $hub->id;
        $hub->checkReadiness();
        $units = $kit->instances()->lockForUpdate()->get();
        foreach ($units as $unit) {
            $unit->checkStock($hub->warehouse_id);
        }
        if ($order->status !== 'completed') {
            return;
        }
        if (! $confirm) {
            throw ValidationException::withMessages(['kit_id' => 'Подтвердите передачу комплекта клиенту.']);
        }
        $order->handover = ['hub' => $hub->id, 'parts' => $hub->parts()->pluck('device_instances.id')->all(),
            'units' => $units->modelKeys(), 'actor' => auth()->user()->login, 'date' => now('Europe/Moscow')->toDateTimeString()];
        $hub->status = 'active';
        $hub->warehouse_id = null;
        $hub->save();
        $hub->syncParts();
        ProHistory::record($hub, 'Передача клиенту', ['Заказ' => $order->id, 'Комплект' => $kit->id]);
        foreach ($units as $unit) {
            $unit->saveRevision(['status' => 'active'], $unit->revision, auth()->user()->login, now('Europe/Moscow')->toDateString(), true);
        }
        ProHistory::record($kit, 'Передан клиенту', ['Заказ' => $order->id, 'Хаб' => $hub->id, 'Устройства' => $units->map(fn ($i) => DeviceInstance::number($i->id))->all()]);
    }

    public static function receive(Order $order, int $warehouse): void
    {
        if (! $order->handover || ! $order->reserved_hub_id || $order->returned_at) {
            throw ValidationException::withMessages(['kit_id' => 'Нет выданного комплекта для возврата.']);
        }
        $hub = Hub::lockForUpdate()->findOrFail($order->reserved_hub_id);
        $hub->warehouse_id = $warehouse;
        $hub->status = 'assembly';
        $hub->inspection = null;
        $hub->save();
        $hub->syncParts();
        ProHistory::record($hub, 'Возврат с комплектом', ['Заказ' => $order->id, 'Склад' => $warehouse]);
        foreach ($order->handover['units'] as $id) {
            $unit = DeviceInstance::lockForUpdate()->findOrFail($id);
            $unit->saveRevision(['status' => 'returned', 'warehouse_id' => $warehouse], $unit->revision, auth()->user()->login, now('Europe/Moscow')->toDateString(), true);
        }
        $order->returned_at = now();
        $order->reserved_hub_id = null;
        $order->revision++;
        $order->save();
        ProHistory::record($order, 'Комплект принят от клиента', ['Склад' => $warehouse]);
        ProHistory::record(Kit::findOrFail($order->kit_id), 'Возврат комплекта', ['Заказ' => $order->id, 'Склад' => $warehouse]);
    }
}
