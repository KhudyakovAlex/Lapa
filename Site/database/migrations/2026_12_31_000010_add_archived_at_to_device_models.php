<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });

        // Не трогаем черновики, у которых ещё нет ни предложений, ни истории.
        DB::table('device_models')
            ->whereNotIn('id', DB::table('device_offers')->select('device_model_id'))
            ->where(function ($query) {
                $query->whereIn('id', DB::table('device_instances')->select('device_model_id'))
                    ->orWhereIn('id', DB::table('marketplace_purchases')->select('device_model_id'));
            })->update(['archived_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
