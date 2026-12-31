<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->nullable();
            $table->unsignedInteger('sales_count')->nullable();
            $table->string('seller')->nullable();
            $table->decimal('seller_rating', 5, 2)->nullable();
            $table->boolean('seller_rating_percent')->default(false);
            $table->date('checked_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_offers', function (Blueprint $table) {
            $table->dropColumn(['rating', 'reviews_count', 'sales_count', 'seller', 'seller_rating', 'seller_rating_percent', 'checked_on']);
        });
    }
};
