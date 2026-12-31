<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->cascadeOnDelete();
            $table->boolean('discover');
            $table->unsignedInteger('checked');
            $table->unsignedInteger('changed');
            $table->unsignedInteger('added');
            $table->unsignedInteger('skipped');
            $table->string('failure', 16)->nullable();
            $table->timestamp('created_at');
            $table->index(['marketplace_account_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_sync_runs');
    }
};
