<?php

namespace App\Services\AddressMap;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

class Search
{
    private Connection $db;

    public function __construct(Index $index)
    {
        $this->db = $index->connection();
    }

    public function ready(string $version): bool
    {
        return $this->releaseDigest($version) !== null;
    }

    public function releaseDigest(string $version): ?string
    {
        return $this->db->table('releases')->where('version', $version)->whereNotNull('ready_at')->value('digest');
    }

    public function suggest(string $version, string $query, ?string $region): array
    {
        $normalized = implode(' ', Index::queryWords($query));
        $number = '';
        $numberPattern = '(?:(?:владение|здание|сооружение|строение|корпус) )?\d+[\pL\d/]*(?: (?:корпус|строение|литера|часть) [\pL\d/]+)*';
        if (preg_match('~(?:^| )('.$numberPattern.')$~u', $normalized, $match, PREG_OFFSET_CAPTURE)) {
            $number = Index::number($match[1][0]);
            $normalized = trim(substr($normalized, 0, $match[1][1]));
        }
        $words = array_values(array_unique(array_filter(explode(' ', $normalized))));
        if (! $words || count($words) > 16) {
            return [];
        }
        $branches = $this->db->table('branches')->where('version', $version);
        $last = array_pop($words);
        foreach ($words as $term) {
            $branches->whereIn('id', $this->db->table('terms')->select('branch')
                ->where('version', $version)->whereIn('term', Index::termAlternatives($term)));
        }
        $ending = $this->db->table('terms')->select('branch')->where('version', $version);
        if (ctype_digit($last)) {
            $ending->where('term', $last);
        } else {
            $ending->where(fn ($query) => $query->where('term', 'like', $last.'%')
                ->orWhereIn('term', Index::termAlternatives($last)));
        }
        $branches->whereIn('id', $ending);
        $results = $this->db->table('addresses')->where(['addresses.version' => $version, 'listed' => true])
            ->joinSub($branches->select('id', 'region'), 'branch_filter', 'addresses.branch', '=', 'branch_filter.id');
        if ($number !== '') {
            $results->where('addresses.number', 'like', $number.'%')
                ->orderByRaw('CASE WHEN number = ? THEN 0 ELSE 1 END', [$number]);
        }
        if ($region) {
            $results->orderByRaw('CASE WHEN region = ? THEN 0 ELSE 1 END', [$region]);
        }
        // На коротком префиксе совпадают сотни тысяч домов. Сортируем только данные из индекса.
        $ids = $results->orderBy('source')->orderBy('number')->orderBy('addresses.id')->limit(12)
            ->pluck('addresses.id');
        if ($ids->isEmpty()) {
            return [];
        }
        $rows = $this->db->table('addresses')->whereIntegerInRaw('id', $ids->all())
            ->get(['id', 'key', 'label', 'source'])->keyBy('id');

        // Для выбора в редакторе нужна только однозначная точка. Контуры здесь не читаем.
        $points = $this->db->table('links')->where('links.version', $version)
            ->whereIntegerInRaw('address', $ids->all())
            ->join('features', 'features.id', '=', 'links.feature')
            ->get(['address', 'longitude', 'latitude'])->groupBy('address');

        return $ids->filter(fn ($id) => $rows->has($id))->map(function ($id) use ($rows, $points) {
            $row = $rows->get($id);
            $matches = $points->get($id);
            $row->point = $matches?->count() === 1 ? [$matches[0]->longitude, $matches[0]->latitude] : null;
            unset($row->id);

            return $row;
        })->values()->all();
    }

    public function address(string $version, string $key): ?array
    {
        $address = $this->db->table('addresses')->where(['version' => $version, 'key' => $key])->first();
        if (! $address) {
            return null;
        }
        $features = $this->db->table('links')->where(['links.version' => $version, 'address' => $address->id])
            ->join('features', 'features.id', '=', 'links.feature')
            ->orderBy('features.key')->get(['features.*', 'links.basis']);
        $geometry = $features->map(fn ($feature) => $this->feature($feature))->all();
        $positions = array_column($geometry, 'point');
        $first = count($geometry) === 1 ? $geometry[0] : null;

        return [
            'version' => $version, 'key' => $key, 'gar_id' => $address->source === 'gar' ? $key : null,
            'label' => $address->label, 'source' => $address->source,
            'parts' => json_decode($address->parts, true, flags: JSON_THROW_ON_ERROR),
            'precision' => $first['precision'] ?? ($positions ? 'ambiguous' : 'text'),
            'point' => $first['point'] ?? null, 'bounds' => $first['bounds'] ?? null,
            'buildings' => array_column($geometry, 'key'), 'features' => $geometry,
        ];
    }

    public function building(string $version, string $key): ?array
    {
        $feature = $this->db->table('features')->where(['version' => $version, 'key' => $key])->first();
        if (! $feature) {
            return null;
        }
        $grouped = $this->addressesFor($version, [$feature->id]);

        return ['version' => $version, 'feature' => $this->feature($feature),
            'addresses' => $grouped->get($feature->id, collect())->values()->all()];
    }

    public function point(string $version, float $lon, float $lat, int $radius): array
    {
        $latPad = $radius / 110900;
        $lonPad = min(180, $latPad / max(0.001, cos(deg2rad($lat))));
        $left = $lon - $lonPad;
        $right = $lon + $lonPad;
        $ranges = match (true) {
            $left < -180 => [[$left + 360, 180], [-180, $right]],
            $right > 180 => [[$left, 180], [-180, $right - 360]],
            default => [[$left, $right]],
        };
        $cells = $this->db->table('cells')->where('version', $version)
            ->where(function ($query) use ($ranges, $lat, $latPad) {
                foreach ($ranges as [$west, $east]) {
                    [$minX, $minY] = Index::tile($west, $lat + $latPad);
                    [$maxX, $maxY] = Index::tile($east, $lat - $latPad);
                    $query->orWhere(fn ($box) => $box->whereBetween('x', [$minX, $maxX])->whereBetween('y', [$minY, $maxY]));
                }
            });
        $features = $this->db->table('features')->where('version', $version)
            ->whereIn('id', $cells->select('feature'))
            ->where('south', '<=', $lat + $latPad)->where('north', '>=', $lat - $latPad)
            ->where(function ($query) use ($ranges) {
                $query->whereColumn('west', '>', 'east');
                foreach ($ranges as [$west, $east]) {
                    $query->orWhere(fn ($box) => $box->where('west', '<=', $east)->where('east', '>=', $west));
                }
            })
            ->get();
        $containing = $nearby = [];
        foreach ($features as $row) {
            $feature = $this->feature($row);
            if (Index::contains($feature['geometry'], $lon, $lat)) {
                $containing[$row->id] = ['key' => $row->key, 'distance' => 0];

                continue;
            }
            $distance = $this->distance($lon, $lat, $row->longitude, $row->latitude);
            if ($distance <= $radius) {
                $nearby[$row->id] = ['key' => $row->key, 'distance' => (int) round($distance)];
            }
        }
        uasort($nearby, fn ($a, $b) => [$a['distance'], $a['key']] <=> [$b['distance'], $b['key']]);
        $addresses = $this->addressesFor($version, [...array_keys($containing), ...array_keys($nearby)]);
        $results = fn ($items) => collect($items)->map(fn ($object, $id) => $object + [
            'addresses' => $addresses->get($id, collect())->values()->all(),
        ])->filter(fn ($object) => $object['addresses'])->take(12)->values()->all();

        return ['version' => $version, 'point' => [$lon, $lat],
            'inside' => $results($containing), 'nearby' => $results($nearby)];
    }

    private function addressesFor(string $version, array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }

        return $this->db->table('links')->where('links.version', $version)->whereIntegerInRaw('feature', $ids)
            ->join('addresses', 'addresses.id', '=', 'links.address')->where('listed', true)
            ->orderBy('source')->orderBy('addresses.key')->get(['feature', 'addresses.key', 'label', 'source', 'basis'])
            ->groupBy('feature')->map(fn ($rows) => $rows->map(fn ($row) => [
                'key' => $row->key, 'label' => $row->label, 'source' => $row->source, 'basis' => $row->basis,
            ]));
    }

    private function feature(object $row): array
    {
        $geometry = json_decode($row->geometry, true, flags: JSON_THROW_ON_ERROR);

        return ['key' => $row->key, 'point' => [$row->longitude, $row->latitude],
            'bounds' => [$row->west, $row->south, $row->east, $row->north], 'geometry' => $geometry,
            'precision' => $geometry['type'] === 'Point' ? 'point' : 'contour', 'basis' => $row->basis ?? 'osm'];
    }

    private function distance(float $lon, float $lat, float $otherLon, float $otherLat): float
    {
        $a = sin(deg2rad($otherLat - $lat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($otherLat)) * sin(deg2rad($otherLon - $lon) / 2) ** 2;

        return 12742000 * asin(sqrt(min(1, $a)));
    }
}
