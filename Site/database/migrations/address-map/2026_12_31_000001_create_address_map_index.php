<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('releases', function (Blueprint $table) {
            $table->string('version', 48)->primary();
            $table->string('digest', 64);
            $table->timestamp('ready_at')->nullable();
        });
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('version', 48);
            $table->string('key', 64);
            $table->string('region', 2);
            $table->unique(['version', 'key']);
        });
        Schema::create('terms', function (Blueprint $table) {
            $table->string('version', 48);
            $table->string('term', 80);
            $table->unsignedBigInteger('branch');
            $table->primary(['version', 'term', 'branch']);
        });
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->string('version', 48);
            $table->string('key', 64);
            $table->unsignedBigInteger('branch');
            $table->string('number', 100);
            $table->string('source', 3);
            $table->string('match_key', 64)->nullable();
            $table->boolean('listed')->default(true);
            $table->text('label');
            $table->json('parts');
            $table->unique(['version', 'key']);
            $table->index(['version', 'branch', 'number']);
            $table->index(['version', 'source', 'match_key']);
        });
        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('version', 48);
            $table->string('key', 25);
            $table->double('longitude');
            $table->double('latitude');
            $table->double('west');
            $table->double('south');
            $table->double('east');
            $table->double('north');
            $table->json('geometry');
            $table->unique(['version', 'key']);
        });
        Schema::create('cells', function (Blueprint $table) {
            $table->string('version', 48);
            $table->unsignedSmallInteger('x');
            $table->unsignedSmallInteger('y');
            $table->unsignedBigInteger('feature');
            $table->primary(['version', 'x', 'y', 'feature']);
        });
        Schema::create('links', function (Blueprint $table) {
            $table->string('version', 48);
            $table->unsignedBigInteger('address');
            $table->unsignedBigInteger('feature');
            $table->string('basis', 30);
            $table->primary(['version', 'address', 'feature']);
            $table->index(['version', 'feature']);
        });
    }

    public function down(): void
    {
        foreach (['links', 'cells', 'features', 'addresses', 'terms', 'branches', 'releases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
