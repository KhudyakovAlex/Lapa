<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сначала отбираем 12 идентификаторов без чтения текста адреса и JSON по каждой строке.
        Schema::table('addresses', function (Blueprint $table) {
            $table->index(['version', 'branch', 'listed', 'number', 'source'], 'address_suggestions');
            // Широкий префикс города позволяет читать в порядке выдачи до первых 12 совпадений.
            $table->index(['version', 'listed', 'source', 'number', 'id', 'branch'], 'address_listing');
        });
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropIndex(['version', 'branch', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->index(['version', 'branch', 'number']);
        });
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropIndex('address_suggestions');
            $table->dropIndex('address_listing');
        });
    }
};
