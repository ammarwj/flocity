<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §2 `permissions`, `role_permissions`. `role_scope` menjaga agar
     * permission ber-scope entitas tidak bisa dilekatkan ke role platform
     * — tanpa kolom itu satu tabel pivot tidak bisa membedakan role_id
     * milik tabel yang mana.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('scope');
            $table->text('description')->nullable();
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE permissions ADD CONSTRAINT permissions_scope_check '.
            "CHECK (scope IN ('platform','entity'))"
        );

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('role_scope');
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['role_id', 'role_scope', 'permission_id']);
        });

        DB::statement(
            'ALTER TABLE role_permissions ADD CONSTRAINT role_permissions_role_scope_check '.
            "CHECK (role_scope IN ('platform','entity'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
    }
};
