<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class DeviceInstanceEvent extends Model
{
    protected $fillable = ['status', 'warehouse_id', 'location', 'tracking', 'actor', 'occurred_on'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function formatOccurrence(string $dateFormat = 'd.m.Y', string $timeFormat = 'H:i'): string
    {
        $date = Carbon::parse($this->occurred_on)->format($dateFormat);
        $recorded = $this->created_at?->timezone('Europe/Moscow');

        // При вводе задним числом известно только число поступления.
        return $recorded?->toDateString() === $this->occurred_on
            ? $date.' '.$recorded->format($timeFormat)
            : $date;
    }
}
