<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_categories', function (Blueprint $table) {
            $table->string('hub_part_key', 32)->nullable()->unique();
        });

        Schema::create('hub_device_instances', function (Blueprint $table) {
            $table->foreignId('hub_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_instance_id')->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_device_instances');
        Schema::table('catalog_categories', function (Blueprint $table) {
            $table->dropUnique(['hub_part_key']);
            $table->dropColumn('hub_part_key');
        });
    }
};
