<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->string('observed_status', 100)->nullable();
            $table->timestamp('status_checked_at')->nullable();
            $table->unsignedInteger('status_revision')->default(0);
        });

        Schema::create('marketplace_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_purchase_id')->constrained()->restrictOnDelete();
            $table->string('previous_status', 100)->nullable();
            $table->string('status', 100);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_status_events');
        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->dropColumn(['observed_status', 'status_checked_at', 'status_revision']);
        });
    }
};
