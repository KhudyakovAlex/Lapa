<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->unsignedInteger('units_per_pack')->nullable();
            $table->decimal('confirmed_amount', 12, 2)->nullable();
        });

        Schema::table('device_instances', function (Blueprint $table) {
            $table->foreignId('marketplace_purchase_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('purchase_unit')->nullable();
            $table->unique(['marketplace_purchase_id', 'purchase_unit'], 'purchase_unit_unique');
        });
    }

    public function down(): void
    {
        Schema::table('device_instances', function (Blueprint $table) {
            $table->dropForeign(['marketplace_purchase_id']);
            $table->dropUnique('purchase_unit_unique');
            $table->dropColumn(['marketplace_purchase_id', 'purchase_unit']);
        });

        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->dropColumn(['units_per_pack', 'confirmed_amount']);
        });
    }
};
