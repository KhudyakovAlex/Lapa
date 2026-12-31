<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DevicePhoto extends Model
{
    protected $fillable = ['device_model_id', 'path', 'sort_order'];

    public static function removeFileAfterCommit(?string $path): void
    {
        if (! $path || ! preg_match('~^uploads/catalog/[\w-]+\.\w+$~D', $path)) {
            return;
        }

        DB::afterCommit(function () use ($path) {
            if (is_file(public_path($path)) && ! self::where('path', $path)->exists()) {
                unlink(public_path($path));
            }
        });
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }
}
