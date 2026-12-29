<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_model_id')->constrained('device_models')->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        foreach (DB::table('device_models')->whereNotNull('photo_path')->get(['id', 'photo_path']) as $model) {
            DB::table('device_photos')->insert([
                'device_model_id' => $model->id,
                'path' => $model->photo_path,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('device_models', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('description');
        });

        foreach (DB::table('device_photos')->orderBy('id')->get() as $photo) {
            DB::table('device_models')
                ->where('id', $photo->device_model_id)
                ->whereNull('photo_path')
                ->update(['photo_path' => $photo->path]);
        }

        Schema::dropIfExists('device_photos');
    }
};
