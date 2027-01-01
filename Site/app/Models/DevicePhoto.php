<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DevicePhoto extends Model
{
    protected $fillable = ['device_model_id', 'path', 'sort_order'];

    public static function thumbnails(): array
    {
        $directory = public_path('build/catalog');

        return is_dir($directory) ? array_flip(scandir($directory, SCANDIR_SORT_NONE)) : [];
    }

    public static function removeFileAfterCommit(?string $path): void
    {
        if (! $path || ! preg_match('~^uploads/catalog/[\w-]+\.\w+$~D', $path)) {
            return;
        }

        DB::afterCommit(function () use ($path) {
            if (self::where('path', $path)->exists()) {
                return;
            }
            foreach ([$path, 'build/catalog/'.basename($path).'.webp'] as $file) {
                if (is_file(public_path($file))) {
                    unlink(public_path($file));
                }
            }
        });
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }
}
