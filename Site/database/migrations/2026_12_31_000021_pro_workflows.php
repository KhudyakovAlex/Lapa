<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pro_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 32);
            $table->unsignedBigInteger('subject_id');
            $table->index(['subject', 'subject_id']);
            $table->string('actor');
            $table->string('action');
            $table->json('details');
            $table->timestamp('created_at');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->json('works')->nullable();
            $table->dateTime('visit_from')->nullable();
            $table->dateTime('visit_to')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('kit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reserved_hub_id')->nullable()->unique()->constrained('hubs')->restrictOnDelete();
            $table->json('handover')->nullable();
            $table->timestamp('returned_at')->nullable();
        });
        DB::table('orders')->whereNotNull('employee_id')->update([
            'assigned_user_id' => DB::raw('(select user_id from employees where employees.id = orders.employee_id)'),
        ]);
        Schema::table('hubs', function (Blueprint $table) {
            $table->json('inspection')->nullable();
        });
        foreach (['hubs', 'device_instances'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('destination_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            });
        }
        Schema::table('device_instances', function (Blueprint $table) {
            $table->uuid('batch_token')->nullable()->unique();
            $table->string('batch_actor')->nullable();
            $table->string('transfer_stage', 24)->nullable();
            $table->boolean('awaiting_return')->default(false);
        });
        DB::table('device_instances')->whereIn('status', ['shipped', 'active'])->update(['awaiting_return' => true]);
        DB::table('device_instances')->whereIn('id', DB::table('hub_device_instances')->select('device_instance_id'))->update(['status' => 'mounted']);
        Schema::table('device_issues', function (Blueprint $table) {
            $table->boolean('blocking')->default(false);
            $table->unsignedInteger('revision')->default(1);
        });
    }

    public function down(): void
    {
        if (DB::table('hubs')->whereNotNull('destination_id')->exists() || DB::table('device_instances')->whereNotNull('destination_id')->exists()
            || DB::table('orders')->whereNotNull('reserved_hub_id')->exists()) {
            throw new RuntimeException('Сначала завершите перемещения и освободите резервы.');
        }
        DB::table('device_instances')->where('status', 'mounted')->whereNotNull('warehouse_id')->update(['status' => 'stored']);
        DB::table('device_instances')->where('status', 'mounted')->update(['status' => 'active']);
        Schema::table('device_issues', fn (Blueprint $table) => $table->dropColumn(['blocking', 'revision']));
        Schema::table('device_instances', function (Blueprint $table) {
            $table->dropUnique(['batch_token']);
            $table->dropColumn(['batch_token', 'batch_actor', 'transfer_stage', 'awaiting_return']);
        });
        foreach (['hubs', 'device_instances'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('destination_id'));
        }
        Schema::table('hubs', fn (Blueprint $table) => $table->dropColumn('inspection'));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['reserved_hub_id']);
            foreach (['assigned_user_id', 'kit_id', 'reserved_hub_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['revision', 'works', 'visit_from', 'visit_to', 'handover', 'returned_at']);
        });
        Schema::drop('pro_events');
    }
};
