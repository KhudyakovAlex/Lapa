<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AddressMap\Import;
use App\Services\AddressMap\Index;
use App\Services\AddressMap\Release;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AddressMapTest extends TestCase
{
    public function test_text_search_and_reverse_lookup_use_the_same_release(): void
    {
        config(['address-map.connection' => 'sqlite', 'database.connections.sqlite.prefix' => 'am_']);
        $this->artisan('migrate', ['--database' => 'sqlite', '--path' => 'database/migrations/address-map'])
            ->assertSuccessful();
        $directory = sys_get_temp_dir().'/lapa-map-'.bin2hex(random_bytes(6));
        File::makeDirectory($directory);
        $geometry = ['type' => 'Polygon', 'coordinates' => [
            [[39.8, 57.6], [39.805, 57.6], [39.805, 57.605], [39.8, 57.605], [39.8, 57.6]],
            [[39.802, 57.602], [39.803, 57.602], [39.803, 57.603], [39.802, 57.603], [39.802, 57.602]],
        ]];
        $parts = ['region_code' => '76', 'path' => ['Ярославская область', 'Ярославль', 'улица Свободы'],
            'locality' => 'Ярославль', 'street' => 'улица Свободы'];
        try {
            File::put($directory.'/features.ndjson', json_encode(['key' => 'w123', 'bounds' => [39.8, 57.6, 39.805, 57.605],
                'point' => [39.801, 57.601], 'geometry' => $geometry], JSON_THROW_ON_ERROR)."\n");
            $addresses = [
                ['key' => 'gar-1', 'source' => 'gar', 'parts' => $parts + ['number' => '12 корпус 2']],
                ['key' => 'gar-2', 'source' => 'gar', 'parts' => $parts + ['number' => '12 строение 2']],
                ['key' => 'osm-w123-0', 'source' => 'osm', 'feature' => 'w123', 'parts' => $parts + ['number' => '12к2']],
            ];
            File::put($directory.'/addresses.ndjson', implode("\n", array_map(json_encode(...), $addresses)));
            (new Import(app(Index::class)))->run('fixture', $directory, 'fixture-digest');
        } finally {
            File::deleteDirectory($directory);
        }

        $url = '/dev/address-map/';
        $this->postJson('/pro/address-map/suggest')->assertRedirect('/pro/login');
        $this->actingAs(new User(['status' => 'active']));
        $this->postJson('/pro/address-map/suggest', ['version' => 'fixture', 'query' => 'Свободы 12', 'region' => '76'])
            ->assertOk()->assertJsonCount(2, 'items');
        $this->postJson($url.'suggest', ['version' => 'fixture', 'query' => 'Городской округ г. Ярославль, Свободы 12 корп. 2'])
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.key', 'gar-1');
        $this->postJson($url.'address', ['version' => 'fixture', 'key' => 'gar-2'])
            ->assertOk()->assertJsonPath('precision', 'text')->assertJsonPath('point', null);
        $this->postJson($url.'building', ['version' => 'fixture', 'key' => 'w123'])
            ->assertOk()->assertJsonCount(1, 'addresses')->assertJsonPath('addresses.0.key', 'gar-1');
        $this->postJson($url.'point', ['version' => 'fixture', 'lon' => 39.801, 'lat' => 57.601])
            ->assertOk()->assertJsonPath('inside.0.addresses.0.key', 'gar-1');
        $this->postJson($url.'point', ['version' => 'fixture', 'lon' => 39.8025, 'lat' => 57.6025])
            ->assertOk()->assertJsonCount(0, 'inside');
        $this->postJson($url.'suggest', ['version' => 'different', 'query' => 'Ярославль'])
            ->assertConflict();
    }

    public function test_containment_wraps_the_antimeridian(): void
    {
        $polygon = ['type' => 'Polygon', 'coordinates' => [
            [[179.99, 65], [-179.99, 65], [-179.99, 65.01], [179.99, 65.01], [179.99, 65]],
        ]];
        $this->assertTrue(Index::contains($polygon, 179.995, 65.005));
        $this->assertTrue(Index::contains($polygon, -179.995, 65.005));
        $this->assertFalse(Index::contains($polygon, 179.98, 65.005));
    }

    public function test_activation_keeps_old_release_available_and_rejects_broken_archive(): void
    {
        config(['address-map.connection' => 'sqlite']);
        $this->artisan('migrate', ['--database' => 'sqlite', '--path' => 'database/migrations/address-map'])
            ->assertSuccessful();
        $public = $this->app->publicPath();
        $sandbox = sys_get_temp_dir().'/lapa-map-'.bin2hex(random_bytes(6));
        $this->app->usePublicPath($sandbox);
        $db = app(Index::class)->connection();
        try {
            foreach (['fixture-a', 'fixture-b'] as $version) {
                $directory = Release::directory($version);
                File::makeDirectory($directory, recursive: true);
                $files = ['a.pmtiles' => str_pad("PMTiles\x03", 127, "\0"), 'index.json' => '{"1/2":"76"}'];
                foreach ($files as $name => $contents) {
                    File::put($directory.'/'.$name, $contents);
                }
                File::put($directory.'/manifest.json', json_encode([
                    'version' => $version, 'regions' => ['76' => []],
                    'overview' => 'a.pmtiles', 'index' => 'index.json', 'archives' => ['76' => 'a.pmtiles'],
                    'files' => array_map(fn ($value) => hash('sha256', $value), $files),
                ], JSON_THROW_ON_ERROR));
                $db->table('releases')->insert([
                    'version' => $version, 'digest' => Release::verify($version), 'ready_at' => now(),
                ]);
            }
            $this->artisan('address-map:release', ['version' => 'fixture-a', '--activate' => true])->assertSuccessful();
            $this->artisan('address-map:release', ['version' => 'fixture-b', '--activate' => true])->assertSuccessful();
            $this->postJson('/dev/address-map/suggest', ['version' => 'fixture-a', 'query' => 'Рыбинск'])->assertOk();
            $this->artisan('address-map:release', ['version' => 'fixture-a', '--activate' => true])->assertSuccessful();
            File::put(Release::directory('fixture-b').'/a.pmtiles', 'broken');
            $this->artisan('address-map:release', ['version' => 'fixture-b', '--activate' => true])->assertFailed();
            $this->assertSame('fixture-a', json_decode(File::get(public_path('address-map/current.json')), true)['version']);
        } finally {
            $this->app->usePublicPath($public);
            File::deleteDirectory($sandbox);
        }
    }
}
