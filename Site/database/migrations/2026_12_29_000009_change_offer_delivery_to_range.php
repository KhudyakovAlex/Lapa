<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->unsignedSmallInteger('delivery_from')->nullable()->after('price');
            $table->unsignedSmallInteger('delivery_to')->nullable()->after('delivery_from');
            $table->dropColumn('delivery');
        });
    }

    public function down(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->string('delivery')->nullable()->after('price');
            $table->dropColumn(['delivery_from', 'delivery_to']);
        });
    }
};
