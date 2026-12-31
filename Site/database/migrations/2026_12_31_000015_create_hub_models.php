<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('hub_hardware_versions', 'hub_models');
        Schema::table('hub_models', fn (Blueprint $table) => $table->text('notes')->nullable());
        Schema::table('hubs', fn (Blueprint $table) => $table->renameColumn('hardware_version_id', 'hub_model_id'));

        Schema::create('hub_model_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_model_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_model_id')->constrained()->restrictOnDelete();
        });
        Schema::table('hub_device_instances', function (Blueprint $table) {
            // До появления конфигураций детали могли устанавливаться без позиции.
            $table->foreignId('hub_model_slot_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['hub_id', 'hub_model_slot_id']);
        });
        $this->renamePanel('hardware-versions', 'hub-models', 'Модели хабов');
    }

    public function down(): void
    {
        Schema::table('hub_device_instances', function (Blueprint $table) {
            $table->dropUnique(['hub_id', 'hub_model_slot_id']);
            $table->dropConstrainedForeignId('hub_model_slot_id');
        });
        Schema::drop('hub_model_slots');
        Schema::table('hubs', fn (Blueprint $table) => $table->renameColumn('hub_model_id', 'hardware_version_id'));
        Schema::table('hub_models', fn (Blueprint $table) => $table->dropColumn('notes'));
        Schema::rename('hub_models', 'hub_hardware_versions');
        $this->renamePanel('hub-models', 'hardware-versions', 'Аппаратные версии');
    }

    private function renamePanel(string $from, string $to, string $title): void
    {
        DB::table('resources')->where(['origin_module' => 'pro', 'object_type' => 'panel', 'object_key' => $from])
            ->update(['object_key' => $to, 'title' => $title]);
    }
};
