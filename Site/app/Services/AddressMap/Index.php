<?php

namespace App\Services\AddressMap;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

class Index
{
    public const ZOOM = 14;

    public function connection(): Connection
    {
        $name = config('address-map.connection');
        if ($name === 'address_map' && ! config('database.connections.address_map')) {
            config(['database.connections.address_map' => array_replace(config('database.connections.mysql'), [
                'url' => null,
                'database' => config('address-map.database'),
                'prefix' => config('address-map.prefix'),
                'prefix_indexes' => false,
            ])]);
        }

        return DB::connection($name);
    }

    public static function words(string $text): array
    {
        $text = str_replace('ё', 'е', mb_strtolower($text));
        $text = preg_replace('/(\d)\s+(?=[а-яa-z](?:\W|$))/u', '$1', $text);
        $text = preg_replace('/(\d)\s*\/\s*(\d)/u', '$1/$2', $text);
        $text = preg_replace('/(?<=[\dа-я])\s*(корп(?:ус)?|стр(?:оение)?|лит(?:ера)?)\.?\s*(?=\d)/u', ' $1 ', $text);
        $text = preg_replace('/(?<=\d)\s*к\.?\s*(?=\d)/u', ' корпус ', $text);
        $aliases = [
            'к' => 'корпус', 'корп' => 'корпус', 'стр' => 'строение', 'лит' => 'литера',
            'обл' => 'область', 'респ' => 'республика', 'просп' => 'проспект',
            'пер' => 'переулок', 'наб' => 'набережная', 'ш' => 'шоссе',
        ];
        $ignored = ['рф', 'россия', 'г', 'город', 'ул', 'улица', 'д', 'дом'];
        $words = preg_split('~[^\pL\pN/]+~u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(array_map(fn ($word) => $aliases[$word] ?? $word, $words),
            fn ($word) => ! in_array($word, $ignored, true)));
    }

    public static function queryWords(string $value): array
    {
        $parts = preg_split('/\s*,\s*/u', $value);
        if (count($parts) >= 3) {
            $parts = array_filter($parts, fn ($part) => ! preg_match('~\sс\.?\s*/\s*п\.?$~iu', $part));
        }
        $text = implode(' ', $parts);
        $text = preg_replace('~(?<![\pL\pN])(?:городской округ|раб\.?\s*пос\.?|рабочий пос[её]лок|р\.?\s*п\.|г\.?\s*т\.|ст\.|пгт|(?:м\s*/\s*р-н|мкр-н|мкр|микрорайон)\.?)(?![\pL\pN])\s*~iu', ' ', $text);
        $text = preg_replace('/(?<!\pL)кв\.?-л(?!\pL)/iu', 'квартал', $text);
        $text = preg_replace_callback('/[\pL]+/u', fn ($match) => preg_match('/[а-яё]/iu', $match[0])
            ? strtr(mb_strtolower($match[0]), ['a' => 'а', 'c' => 'с', 'e' => 'е', 'o' => 'о', 'p' => 'р', 'x' => 'х'])
            : $match[0], $text);

        return self::words($text);
    }

    public static function termAlternatives(string $term): array
    {
        return match ($term) {
            'проезд' => ['проезд', 'пр'],
            'бульвар', 'бул' => ['бульвар', 'бул', 'б'],
            'проспект' => ['проспект', 'кт'],
            'квартал', 'кв' => ['квартал', 'кв'],
            default => [$term],
        };
    }

    public static function number(string $value): string
    {
        // Литера в конце номера дома — часть номера, включая латинские омографы.
        return implode(' ', self::words(strtr(mb_strtolower($value), [
            'a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'k' => 'к', 'm' => 'м',
            'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у',
        ])));
    }

    public static function tile(float $lon, float $lat): array
    {
        $size = 1 << self::ZOOM;
        $lat = deg2rad(max(-85.05112878, min(85.05112878, $lat)));

        return [
            max(0, min($size - 1, (int) floor(($lon + 180) * $size / 360))),
            max(0, min($size - 1, (int) floor((1 - asinh(tan($lat)) / M_PI) / 2 * $size))),
        ];
    }

    public static function contains(array $geometry, float $lon, float $lat): bool
    {
        $polygons = match ($geometry['type']) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => $geometry['coordinates'],
            default => [],
        };
        foreach ($polygons as $rings) {
            if (self::ringContains($rings[0], $lon, $lat)
                && ! array_filter(array_slice($rings, 1), fn ($ring) => self::ringContains($ring, $lon, $lat))) {
                return true;
            }
        }

        return false;
    }

    private static function ringContains(array $ring, float $lon, float $lat): bool
    {
        $xs = array_column($ring, 0);
        $wrap = max($xs) - min($xs) > 180;
        $point = $wrap && $lon < 0 ? $lon + 360 : $lon;
        $inside = false;
        for ($i = 1; $i < count($ring); $i++) {
            [$x1, $y1] = $ring[$i - 1];
            [$x2, $y2] = $ring[$i];
            // Переносим только рёбра, пересекающие 180°.
            if ($wrap) {
                $x1 += $x1 < 0 ? 360 : 0;
                $x2 += $x2 < 0 ? 360 : 0;
            }
            if (($y1 > $lat) !== ($y2 > $lat) && $point < ($x2 - $x1) * ($lat - $y1) / ($y2 - $y1) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
