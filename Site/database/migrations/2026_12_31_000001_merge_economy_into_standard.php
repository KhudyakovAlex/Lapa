<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('device_models')->where('segment', 'economy')->update(['segment' => 'standard']);
    }

    public function down(): void
    {
        // После объединения прежний сегмент модели неизвестен.
    }
};
