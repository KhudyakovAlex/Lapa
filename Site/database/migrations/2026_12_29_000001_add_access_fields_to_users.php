<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login', 32)->unique()->after('id');
            $table->string('status', 16)->default('invited')->after('password');
            $table->boolean('must_change_password')->default(false)->after('status');
            $table->timestamp('disabled_at')->nullable()->after('must_change_password');
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login']);
            $table->dropColumn(['login', 'status', 'must_change_password', 'disabled_at']);
        });
    }
};
