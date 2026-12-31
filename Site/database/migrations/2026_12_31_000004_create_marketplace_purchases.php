<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('marketplace_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_model_id')->constrained()->restrictOnDelete();
            $table->string('shop', 16);
            $table->string('account_name', 80);
            $table->char('line_key', 64);
            $table->string('order_number', 64)->nullable();
            $table->string('product_id', 40)->nullable();
            $table->string('variant', 40)->nullable();
            $table->string('title', 500);
            $table->string('seller')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('price', 12, 2)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('status', 100)->nullable();
            $table->timestamps();
            $table->unique(['marketplace_account_id', 'line_key'], 'purchase_account_line');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_purchases');
    }
};
