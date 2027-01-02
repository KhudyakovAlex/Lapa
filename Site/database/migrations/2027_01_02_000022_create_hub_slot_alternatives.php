<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_slot_alternatives', function (Blueprint $table) {
            $table->foreignId('hub_model_slot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_model_id')->constrained()->restrictOnDelete();
            $table->primary(['hub_model_slot_id', 'device_model_id']);
        });
    }

    public function down(): void
    {
        Schema::drop('hub_slot_alternatives');
    }
};
