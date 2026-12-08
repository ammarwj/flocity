<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §2 `users`. `platform_role_id` NULL-able: hanya staf Flobamora
     * punya nilai, user biasa NULL (CLAUDE.md — tidak ada `plan_id` atau
     * batas fitur apa pun di tabel ini; langganan milik entitas).
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->rawColumn('email', 'CITEXT')->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->text('password_hash');
            $table->foreignId('platform_role_id')->nullable()
                ->constrained('platform_roles')->nullOnDelete();
            $table->string('status')->default('active');
            $table->timestampTz('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT users_status_check '.
            "CHECK (status IN ('active','suspended','banned'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
