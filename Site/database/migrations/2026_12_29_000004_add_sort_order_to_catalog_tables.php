<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_categories', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('title');
        });
        Schema::table('device_models', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
        Schema::table('catalog_categories', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
