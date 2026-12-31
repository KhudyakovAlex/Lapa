<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_protocols', function (Blueprint $table) {
            $table->string('code', 16)->primary();
            $table->string('title', 120);
            $table->string('logo', 64)->nullable();
        });

        Schema::create('marketplaces', function (Blueprint $table) {
            $table->string('code', 16)->primary();
            $table->string('title', 120);
            $table->string('short_title', 120)->nullable();
            $table->string('logo', 64)->nullable();
        });

        Schema::create('marketplace_domains', function (Blueprint $table) {
            $table->string('host', 253)->primary();
            $table->string('marketplace_code', 16);
            $table->foreign('marketplace_code')->references('code')->on('marketplaces')->restrictOnDelete();
        });

        DB::table('device_protocols')->insert([
            ['code' => 'none', 'title' => '— ничего —', 'logo' => null],
            ['code' => 'zigbee', 'title' => 'Zigbee', 'logo' => 'zigbee.svg'],
            ['code' => 'matter_wifi', 'title' => 'Matter по Wi-Fi', 'logo' => 'matter_wifi.svg'],
        ]);
        DB::table('marketplaces')->insert([
            ['code' => 'ozon', 'title' => 'Ozon', 'short_title' => 'Озон', 'logo' => 'ozon.svg'],
            ['code' => 'wb', 'title' => 'Wildberries', 'short_title' => 'ВБ', 'logo' => 'wb.svg'],
            ['code' => 'aliexpress', 'title' => 'AliExpress', 'short_title' => 'АлиЭкспресс', 'logo' => 'aliexpress.svg'],
        ]);

        foreach ([
            'ozon' => ['ozon.ru', 'www.ozon.ru', 'ozon.onelink.me'],
            'wb' => ['wildberries.ru', 'www.wildberries.ru', 'wb.ru'],
            'aliexpress' => ['aliexpress.ru', 'www.aliexpress.ru', 'aliexpress.com', 'www.aliexpress.com', 'a.aliexpress.com', 'aliexpress.link'],
        ] as $code => $hosts) {
            DB::table('marketplace_domains')->insert(array_map(
                fn (string $host) => ['host' => $host, 'marketplace_code' => $code],
                $hosts,
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_domains');
        Schema::dropIfExists('marketplaces');
        Schema::dropIfExists('device_protocols');
    }
};
