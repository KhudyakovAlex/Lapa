<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            $table->string('photo_path')->nullable()->after('description');
            $table->string('protocol', 16)->default('none')->after('photo_path');
        });

        Schema::table('device_offers', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->after('title');
            $table->string('delivery')->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->dropColumn(['price', 'delivery']);
        });
        Schema::table('device_models', function (Blueprint $table) {
            $table->dropColumn(['description', 'photo_path', 'protocol']);
        });
    }
};
