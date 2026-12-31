<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pro_user_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->json('state');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('pro_default_layouts', function (Blueprint $table) {
            $table->string('key', 24)->primary();
            $table->json('state')->nullable();
        });

        DB::table('pro_default_layouts')->insert([
            ['key' => 'catalog'],
            ['key' => 'inventory'],
            ['key' => 'access'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pro_default_layouts');
        Schema::dropIfExists('pro_user_layouts');
    }
};
