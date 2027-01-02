<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class ClientMaintenance
{
    private const MARKER = 'client-maintenance';

    public static function enabled(): bool
    {
        return Storage::disk('local')->fileExists(self::MARKER);
    }

    public static function set(bool $enabled): bool
    {
        $disk = Storage::disk('local');

        return $enabled ? $disk->put(self::MARKER, '1') : $disk->delete(self::MARKER);
    }
}
