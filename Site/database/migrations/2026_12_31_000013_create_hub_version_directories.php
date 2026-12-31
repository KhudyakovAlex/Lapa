<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['hub_hardware_versions', 'hub_firmware_versions'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $title = $table->string('title')->unique();
                if (DB::getDriverName() === 'mysql') {
                    $title->collation('utf8mb4_0900_bin');
                }
            });
        }

        Schema::table('hubs', function (Blueprint $table) {
            $table->foreignId('hardware_version_id')->nullable()->constrained('hub_hardware_versions')->restrictOnDelete();
            $table->foreignId('firmware_version_id')->nullable()->constrained('hub_firmware_versions')->restrictOnDelete();
        });

        DB::transaction(function () {
            DB::table('hubs')->whereNotNull('hardware_version')->where('hardware_version', '!=', '')
                ->select('id', 'hardware_version')->eachById(function ($hub) {
                    $version = DB::table('hub_hardware_versions')->where('title', $hub->hardware_version)->value('id');
                    $version ??= DB::table('hub_hardware_versions')->insertGetId(['title' => $hub->hardware_version]);

                    DB::table('hubs')->where('id', $hub->id)->update(['hardware_version_id' => $version]);
                });
        });

        Schema::table('hubs', fn (Blueprint $table) => $table->dropColumn('hardware_version'));
    }

    public function down(): void
    {
        Schema::table('hubs', fn (Blueprint $table) => $table->string('hardware_version')->nullable());

        DB::table('hubs')->whereNotNull('hardware_version_id')->select('id', 'hardware_version_id')
            ->eachById(function ($hub) {
                $title = DB::table('hub_hardware_versions')->where('id', $hub->hardware_version_id)->value('title');
                DB::table('hubs')->where('id', $hub->id)->update(['hardware_version' => $title]);
            });

        Schema::table('hubs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hardware_version_id');
            $table->dropConstrainedForeignId('firmware_version_id');
        });

        Schema::dropIfExists('hub_firmware_versions');
        Schema::dropIfExists('hub_hardware_versions');
    }
};
