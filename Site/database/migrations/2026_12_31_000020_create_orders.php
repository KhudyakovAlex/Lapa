<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24);
            $table->string('customer_path', 24);
            $table->string('required_type', 24);
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('new');
            $table->string('phone', 32);
            $table->string('address', 500);
            $table->json('address_details');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('delivery_address', 500)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
