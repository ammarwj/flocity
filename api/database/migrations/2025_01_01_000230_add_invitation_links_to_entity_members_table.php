<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Undangan lewat email (keputusan user 2026-12-23): owner mengundang
     * email apa pun; kalau belum punya akun, sistem membuatkannya, dan
     * tautan di email membawa operator ke "buat kata sandi baru" lalu
     * langsung ke entitasnya.
     *
     * - `entity_members.invitation_token_hash`: SHA-256 dari token di
     *   tautan, bukan token mentahnya. Bocornya tabel ini tidak membuat
     *   tautan bisa dipakai. NULL sesudah diterima: tautan sekali pakai.
     * - `entity_members.invitation_expires_at`: tautan berlaku
     *   `config('invitations.ttl_days')` hari.
     * - `users.must_change_password`: akun yang dibuat dari undangan
     *   memakai kata sandi awal bersama. Selama flag ini hidup, sesi akun
     *   itu hanya boleh membuat kata sandi baru (`EnsurePasswordChanged`).
     */
    public function up(): void
    {
        Schema::table('entity_members', function (Blueprint $table) {
            $table->string('invitation_token_hash', 64)->nullable()->unique();
            $table->timestampTz('invitation_expires_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('entity_members', function (Blueprint $table) {
            $table->dropUnique(['invitation_token_hash']);
            $table->dropColumn(['invitation_token_hash', 'invitation_expires_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
        });
    }
};
