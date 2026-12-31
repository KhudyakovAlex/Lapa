<?php

namespace App\Services;

use App\Models\DeviceInstance;
use App\Models\Hub;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransfer
{
    public static function move(Request $request, Hub|DeviceInstance $item): void
    {
        $data = $request->validate(['movement' => ['required', 'in:send,receive'], 'destination_id' => ['required', 'integer', 'exists:warehouses,id']]);
        DB::transaction(function () use ($data, $item, $request) {
            $item = $item->newQuery()->lockForUpdate()->findOrFail($item->id);
            $receiving = $data['movement'] === 'receive';
            $target = (int) $data['destination_id'];
            $hub = $item instanceof Hub;
            if ($hub) {
                KitDelivery::ensureFree($item->id);
            } elseif ($item->hubs()->exists() || DB::table('kit_device_instances')->where('device_instance_id', $item->id)->exists()) {
                throw ValidationException::withMessages(['movement' => 'Устройство уже в составе сборки.']);
            }
            if ($receiving ? $target !== $item->destination_id :
                (! $item->warehouse_id || $item->destination_id || $target === $item->warehouse_id
                || $request->integer('origin_id') !== $item->warehouse_id
                || ! in_array($item->status, $hub ? Hub::STORAGE_STATUSES : DeviceInstance::STORAGE_STAGES, true))) {
                throw ValidationException::withMessages(['movement' => 'Проверьте этап и склады перемещения.']);
            }
            $origin = $item->warehouse_id;
            $item->destination_id = $receiving ? null : $target;
            $item->warehouse_id = $receiving ? $target : null;
            if (! $hub) {
                if ($receiving) {
                    $item->status = $item->transfer_stage;
                    $item->transfer_stage = null;
                } else {
                    $item->transfer_stage = $item->status;
                    $item->status = 'transfer';
                }
                $item->revision++;
            }
            $item->save();
            if ($hub) {
                $item->syncParts();
            } else {
                $item->recordEvent($request->user()->login, now('Europe/Moscow')->toDateString());
            }
            ProHistory::record($item, $receiving ? 'Приёмка на складе' : 'Отправка между складами', ['Со склада' => $origin, 'На склад' => $target]);
        }, 3);
    }
}
