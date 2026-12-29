<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_photos', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('path');
        });
        Schema::table('device_offers', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('url');
        });

        $counters = [];
        foreach (DB::table('device_photos')->orderBy('id')->get(['id', 'device_model_id']) as $row) {
            $key = 'p'.$row->device_model_id;
            $counters[$key] = ($counters[$key] ?? 0) + 1;
            DB::table('device_photos')->where('id', $row->id)->update(['sort_order' => $counters[$key]]);
        }

        $counters = [];
        foreach (DB::table('device_offers')->orderBy('id')->get(['id', 'device_model_id']) as $row) {
            $key = 'o'.$row->device_model_id;
            $counters[$key] = ($counters[$key] ?? 0) + 1;
            DB::table('device_offers')->where('id', $row->id)->update(['sort_order' => $counters[$key]]);
        }
    }

    public function down(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
        Schema::table('device_photos', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
