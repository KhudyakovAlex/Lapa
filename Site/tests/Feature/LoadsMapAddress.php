<?php

namespace Tests\Feature;

use App\Services\AddressMap\Index;

trait LoadsMapAddress
{
    private function loadAddress(string $address): array
    {
        config(['address-map.connection' => 'sqlite']);
        $this->artisan('migrate', ['--database' => 'sqlite', '--path' => 'database/migrations/address-map'])
            ->assertSuccessful();
        $db = app(Index::class)->connection();
        $db->table('releases')->insert(['version' => 'fixture', 'digest' => 'test', 'ready_at' => now()]);
        $db->table('addresses')->insert([
            'version' => 'fixture', 'key' => 'gar-1', 'branch' => 1, 'source' => 'gar', 'number' => '5',
            'label' => $address, 'parts' => json_encode(['number' => '5']),
        ]);

        return ['address_version' => 'fixture', 'address_key' => 'gar-1'];
    }
}
