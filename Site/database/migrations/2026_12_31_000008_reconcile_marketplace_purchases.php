<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->boolean('trust_repeats')->default(false);
            $table->boolean('automatic')->default(false);
            $table->unsignedInteger('observed_quantity')->nullable();
            $table->decimal('observed_amount', 12, 2)->nullable();
            $table->unsignedInteger('review_revision')->default(0);
            $table->boolean('amount_reviewed')->default(false);
        });

        Schema::create('marketplace_amount_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_purchase_id')->constrained()->restrictOnDelete();
            $table->decimal('previous_amount', 12, 2);
            $table->decimal('observed_amount', 12, 2);
            $table->boolean('accepted');
            $table->string('actor');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_amount_events');
        Schema::table('marketplace_purchases', function (Blueprint $table) {
            $table->dropColumn(['trust_repeats', 'automatic', 'observed_quantity', 'observed_amount', 'review_revision', 'amount_reviewed']);
        });
    }
};
