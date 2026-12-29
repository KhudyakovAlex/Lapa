<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });

        Schema::create('resource_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('title');
            $table->string('binding_kind', 16); // global | module
            $table->string('owner_kind', 16);   // platform | project
            $table->string('resource_kind', 16); // db_entity | ui_panel
            $table->timestamps();
        });

        Schema::create('resources', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('resource_type_id')->constrained()->cascadeOnDelete();
            $table->string('origin_kind', 16); // core | shared | project | virtual
            $table->string('origin_module', 128);
            $table->string('object_type', 128);
            $table->string('object_key', 191);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['origin_kind', 'origin_module', 'object_type', 'object_key'], 'uq_resources_origin_object');
            $table->unique(['resource_type_id', 'id'], 'uq_resources_type_id');
        });

        Schema::create('actions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('title');
            $table->foreignId('resource_type_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['resource_type_id', 'name']);
            $table->unique(['resource_type_id', 'id']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('action_id');
            $table->timestamps();

            $table->unique(['role_id', 'resource_type_id', 'resource_id', 'action_id'], 'uq_role_permissions');
            $table->foreign(['resource_type_id', 'action_id'])->references(['resource_type_id', 'id'])->on('actions')->cascadeOnDelete();
            $table->foreign(['resource_type_id', 'resource_id'])->references(['resource_type_id', 'id'])->on('resources')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('actions');
        Schema::dropIfExists('resources');
        Schema::dropIfExists('resource_types');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
    }
};
