<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `password_version` naik satu setiap kali kata sandi berubah (ganti
     * dari dashboard maupun reset lewat email). Nilainya ikut ditanam di
     * JWT sebagai claim `pwv`, dan `VersionedJwtGuard` menolak token yang
     * claim-nya tidak sama dengan kolom ini. Itu yang mencabut sesi di
     * perangkat lain: JWT tidak punya daftar sesi untuk dihapus.
     *
     * Bilangan bulat, bukan timestamp: `iat` JWT beresolusi detik, jadi
     * token yang diterbitkan pada detik yang sama dengan perubahan sandi
     * tidak bisa dibedakan lewat waktu.
     *
     * Default 0 dan token lama tanpa claim `pwv` dibaca sebagai 0, jadi
     * deploy ini tidak me-logout siapa pun.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('password_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_version');
        });
    }
};
