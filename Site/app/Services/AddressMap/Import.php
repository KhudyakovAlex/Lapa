<?php

namespace App\Services\AddressMap;

use Illuminate\Database\Connection;
use RuntimeException;
use SplFileObject;

class Import
{
    private Connection $db;

    public function __construct(Index $index)
    {
        $this->db = $index->connection();
    }

    public function run(string $version, string $input, string $digest): void
    {
        foreach (['features', 'addresses'] as $name) {
            if (! is_file($input.'/'.$name.'.ndjson')) {
                throw new RuntimeException('Нет файла для импорта '.$name);
            }
        }
        $this->db->table('releases')->insertOrIgnore(['version' => $version, 'digest' => $digest]);
        $this->db->transaction(function () use ($version, $input, $digest) {
            $release = $this->db->table('releases')->where('version', $version)->lockForUpdate()->first();
            if ($release->digest !== $digest) {
                throw new RuntimeException('Версия уже назначена другому набору файлов');
            }
            if ($release->ready_at) {
                return;
            }
            foreach ($this->batches($input.'/features.ndjson') as $batch) {
                $this->features($version, $batch);
            }
            $known = [];
            foreach ($this->batches($input.'/addresses.ndjson') as $batch) {
                $this->addresses($version, $batch, $known);
            }
            $this->attachGar($version);
            if (! $this->db->table('addresses')->where('version', $version)->exists()) {
                throw new RuntimeException('Индекс выпуска пуст');
            }
            $this->db->table('releases')->where('version', $version)->update(['ready_at' => now()]);
        });
    }

    private function batches(string $path): iterable
    {
        $file = new SplFileObject($path, 'r');
        $batch = [];
        foreach ($file as $line) {
            if (! is_string($line) || trim($line) === '') {
                continue;
            }
            $batch[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            if (count($batch) === 1000) {
                yield $batch;
                $batch = [];
            }
        }
        if ($batch) {
            yield $batch;
        }
    }

    private function ids(string $table, string $version, array $keys): array
    {
        return $this->db->table($table)->where('version', $version)->whereIn('key', array_unique($keys))
            ->pluck('id', 'key')->all();
    }

    private function features(string $version, array $batch): void
    {
        $data = [];
        foreach ($batch as $item) {
            [$west, $south, $east, $north] = $item['bounds'];
            [$lon, $lat] = $item['point'];
            $data[] = [
                'version' => $version, 'key' => $item['key'], 'longitude' => $lon, 'latitude' => $lat,
                'west' => $west, 'south' => $south, 'east' => $east, 'north' => $north,
                'geometry' => json_encode($item['geometry'], JSON_THROW_ON_ERROR),
            ];
        }
        $this->db->table('features')->insert($data);
        $ids = $this->ids('features', $version, array_column($batch, 'key'));
        $cells = [];
        foreach ($batch as $item) {
            [$west, $south, $east, $north] = $item['bounds'];
            $ranges = $west > $east ? [[$west, 180], [-180, $east]] : [[$west, $east]];
            foreach ($ranges as [$left, $right]) {
                [$minX, $minY] = Index::tile($left, $north);
                [$maxX, $maxY] = Index::tile($right, $south);
                if (($maxX - $minX + 1) * ($maxY - $minY + 1) > 400) {
                    throw new RuntimeException('Чересчур широкий объект '.$item['key']);
                }
                for ($x = $minX; $x <= $maxX; $x++) {
                    for ($y = $minY; $y <= $maxY; $y++) {
                        $cells[] = ['version' => $version, 'x' => $x, 'y' => $y, 'feature' => $ids[$item['key']]];
                    }
                }
            }
        }
        $this->db->table('cells')->insert($cells);
    }

    private function addresses(string $version, array $batch, array &$known): void
    {
        $new = [];
        foreach ($batch as &$row) {
            $parts = $row['parts'];
            $row['branch'] = hash('sha256', json_encode(array_diff_key($parts, ['number' => true]), JSON_THROW_ON_ERROR));
            if (! isset($known[$row['branch']])) {
                $new[$row['branch']] = $parts;
            }
        }
        unset($row);
        if ($new) {
            $this->db->table('branches')->insert(array_map(
                fn ($key, $parts) => ['version' => $version, 'key' => $key, 'region' => $parts['region_code']],
                array_keys($new), array_values($new)
            ));
            $ids = $this->ids('branches', $version, array_keys($new));
            $terms = [];
            foreach ($new as $key => $parts) {
                $words = Index::words(implode(' ', [...$parts['path'], $parts['locality'], $parts['street']]));
                foreach (array_unique($words) as $term) {
                    $terms[] = ['version' => $version, 'term' => mb_substr($term, 0, 80), 'branch' => $ids[$key]];
                }
            }
            foreach (array_chunk($terms, 1000) as $chunk) {
                $this->db->table('terms')->insertOrIgnore($chunk);
            }
            $known += $ids;
        }
        $data = [];
        foreach ($batch as $row) {
            $parts = $row['parts'];
            $number = Index::number($parts['number']);
            $locality = Index::words($parts['locality']);
            $street = Index::words($parts['street']);
            sort($street);
            $match = $number && $locality && ($row['source'] === 'gar' || $parts['street'] !== '')
                ? hash('sha256', implode('|', [$parts['region_code'], implode(' ', $locality), implode(' ', $street), $number]))
                : null;
            $displayNumber = preg_match('/^\d/u', $parts['number']) ? 'д. '.$parts['number'] : $parts['number'];
            $label = implode(', ', [...$parts['path'], $displayNumber]);
            $data[] = [
                'version' => $version, 'key' => $row['key'], 'branch' => $known[$row['branch']],
                'number' => mb_substr($number, 0, 100), 'source' => $row['source'], 'match_key' => $match,
                'label' => $label, 'parts' => json_encode($parts, JSON_THROW_ON_ERROR),
            ];
        }
        $this->db->table('addresses')->insert($data);
        $featureIds = $this->ids('features', $version, array_filter(array_column($batch, 'feature')));
        if ($featureIds) {
            $addressIds = $this->ids('addresses', $version, array_column($batch, 'key'));
            $links = [];
            foreach ($batch as $row) {
                if (isset($row['feature'])) {
                    $links[] = ['version' => $version, 'address' => $addressIds[$row['key']],
                        'feature' => $featureIds[$row['feature']], 'basis' => 'osm-tag'];
                }
            }
            $this->db->table('links')->insert($links);
        }
    }

    private function attachGar(string $version): void
    {
        $unique = fn ($source, $prefix) => $this->db->table('addresses')
            ->where(['source' => $source, 'version' => $version])->where('match_key', 'like', $prefix.'%')
            ->groupBy('match_key')->havingRaw('COUNT(*) = 1')->selectRaw('match_key, MIN(id) AS id')
            ->pluck('id', 'match_key')->all();
        foreach (str_split('0123456789abcdef') as $prefix) {
            $gar = $unique('gar', $prefix);
            $osm = array_intersect_key($unique('osm', $prefix), $gar);
            foreach (array_chunk($osm, 1000, true) as $batch) {
                $features = $this->db->table('links')->where('version', $version)
                    ->whereIntegerInRaw('address', array_values($batch))->pluck('feature', 'address');
                $links = [];
                $matched = [];
                foreach ($batch as $key => $address) {
                    if (isset($features[$address])) {
                        $links[] = ['version' => $version, 'address' => $gar[$key],
                            'feature' => $features[$address], 'basis' => 'exact-address'];
                        $matched[] = $address;
                    }
                }
                if ($links) {
                    $this->db->table('links')->insert($links);
                    $this->db->table('addresses')->where(['version' => $version, 'source' => 'osm'])
                        ->whereIntegerInRaw('id', $matched)->update(['listed' => false]);
                }
            }
        }
    }
}
