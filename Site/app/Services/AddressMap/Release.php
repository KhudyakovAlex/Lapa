<?php

namespace App\Services\AddressMap;

use RuntimeException;

class Release
{
    public const VERSION = '[a-z0-9][a-z0-9-]{0,47}';

    public static function directory(string $version): string
    {
        if (! preg_match('/^'.self::VERSION.'$/D', $version)) {
            throw new RuntimeException('Недопустимый идентификатор выпуска');
        }

        return public_path('address-map/releases/'.$version);
    }

    public static function verify(string $version): string
    {
        $directory = self::directory($version);
        $raw = file_get_contents($directory.'/manifest.json');
        $manifest = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['version'] ?? null) !== $version || empty($manifest['regions'])
            || ! isset($manifest['overview'], $manifest['index'], $manifest['archives'], $manifest['files'])
            || array_diff_key($manifest['regions'], $manifest['archives'])
            || array_diff_key($manifest['archives'], $manifest['regions'])) {
            throw new RuntimeException('Манифест не соответствует выпуску');
        }
        $required = [$manifest['overview'], $manifest['index'], ...array_values($manifest['archives'])];
        foreach (array_unique($required) as $name) {
            if (! preg_match('/^[a-z0-9][a-z0-9.-]+$/D', $name)) {
                throw new RuntimeException('Недопустимая ссылка в манифесте');
            }
            $path = $directory.'/'.$name;
            if (! is_file($path) || ! hash_equals($manifest['files'][$name] ?? '', hash_file('sha256', $path))) {
                throw new RuntimeException('Повреждён файл выпуска '.$name);
            }
            if (str_ends_with($name, '.pmtiles')
                && (filesize($path) < 127 || file_get_contents($path, length: 8) !== "PMTiles\x03")) {
                throw new RuntimeException('Неправильный заголовок архива '.$name);
            }
        }
        $owners = json_decode(file_get_contents($directory.'/'.$manifest['index']), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($owners) || ! $owners) {
            throw new RuntimeException('Указатель архива пуст');
        }
        foreach ($owners as $cell => $owner) {
            if (! preg_match('~^\d{1,4}/\d{1,4}$~D', (string) $cell) || ! isset($manifest['archives'][$owner])) {
                throw new RuntimeException('Недопустимый квадрат в указателе выпуска');
            }
        }

        return hash('sha256', $raw);
    }

    public static function activate(string $version): void
    {
        $path = public_path('address-map/current.json');
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        try {
            $value = json_encode(['version' => $version], JSON_THROW_ON_ERROR)."\n";
            if (file_put_contents($temporary, $value) !== strlen($value) || ! rename($temporary, $path)) {
                throw new RuntimeException('Не удалось переключить указатель выпуска');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
