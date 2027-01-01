<?php

namespace App\Http\Controllers;

use App\Services\AddressMap\Release;
use App\Services\AddressMap\Search;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PDOException;

class AddressMapController
{
    public function __invoke(Request $request, Search $search, string $operation): JsonResponse
    {
        $rules = match ($operation) {
            'suggest' => ['query' => 'required|string|min:2|max:200', 'region' => 'nullable|digits:2'],
            'address' => ['key' => ['required', 'string', 'regex:/^[a-z0-9-]{1,64}$/D']],
            'building' => ['key' => ['required', 'string', 'regex:/^[nwr][0-9]+$/D', 'max:25']],
            'point' => ['lon' => 'required|numeric|between:-180,180', 'lat' => 'required|numeric|between:-85.05112878,85.05112878',
                'radius' => 'nullable|integer|between:1,150'],
        };
        $data = $request->validate(['version' => ['required', 'regex:/^'.Release::VERSION.'$/D']] + $rules);
        $version = $data['version'];
        try {
            $digest = $search->releaseDigest($version);
            if ($digest === null) {
                return response()->json(['message' => 'Выпуск больше недоступен. Откройте актуальную карту.'], 409);
            }
            $result = match ($operation) {
                'suggest' => ['version' => $version, 'items' => $this->suggestions($search, $data, $digest)],
                'address' => $search->address($version, $data['key']),
                'building' => $search->building($version, $data['key']),
                'point' => $search->point($version, $data['lon'], $data['lat'], $data['radius'] ?? 50),
            };
        } catch (QueryException|PDOException) {
            return response()->json(['message' => 'Адресный поиск временно недоступен.'], 503);
        }

        return $result === null
            ? response()->json(['message' => 'Объект не найден.'], 404)
            : response()->json($result, headers: ['Cache-Control' => 'no-store']);
    }

    private function suggestions(Search $search, array $data, string $digest): array
    {
        $query = $data['query'];
        $region = $data['region'] ?? null;
        $version = $data['version'];
        // Дорогие префиксы городов. Строки с номером дома и составные адреса не кешируем.
        if (! preg_match('/^\pL{2,32}$/uD', $query)) {
            return $search->suggest($version, $query, $region);
        }

        // Не более 1024 записей независимо от количества вводимых слов и выпусков.
        $key = hash('sha256', implode('|', [$version, $digest, $region, mb_strtolower($query)]));
        $slot = 'address-prefix-v2:'.(hexdec(substr($key, 0, 4)) % 1024);
        $cached = Cache::get($slot);
        if (($cached['key'] ?? null) === $key) {
            return $cached['items'];
        }
        // Драйвер кеша БД не должен восстанавливать объекты PHP из хранилища.
        $items = array_map(fn ($item) => (array) $item, $search->suggest($version, $query, $region));
        if ($items) {
            Cache::put($slot, compact('key', 'items'), 3600);
        }

        return $items;
    }
}
