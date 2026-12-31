<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_model_id')->constrained()->restrictOnDelete();
            $table->string('status', 24);
            $table->string('serial')->nullable();
            $table->string('ieee', 16)->nullable()->unique();
            $table->string('supplier')->nullable();
            $table->string('purchase_order')->nullable();
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->string('location')->nullable();
            $table->string('tracking')->nullable();
            $table->text('notes')->nullable();
            $table->string('photo')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['device_model_id', 'id']);
        });

        Schema::create('device_instance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_instance_id')->constrained()->restrictOnDelete();
            $table->string('status', 24);
            $table->string('location')->nullable();
            $table->string('tracking')->nullable();
            $table->string('actor');
            $table->date('occurred_on');
            $table->timestamps();
        });

        Schema::create('device_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_instance_id')->constrained()->restrictOnDelete();
            $table->string('stage', 24);
            $table->string('kind');
            $table->text('description');
            $table->date('detected_on');
            $table->string('status', 24);
            $table->text('solution')->nullable();
            $table->date('resolved_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_issues');
        Schema::dropIfExists('device_instance_events');
        Schema::dropIfExists('device_instances');
    }
};
