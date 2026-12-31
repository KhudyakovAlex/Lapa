<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hubs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('serial')->nullable()->unique();
            $table->string('hardware_version')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('kits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('kit_device_instances', function (Blueprint $table) {
            $table->foreignId('kit_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_instance_id')->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kit_device_instances');
        Schema::dropIfExists('kits');
        Schema::dropIfExists('hubs');
    }
};
