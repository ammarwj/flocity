<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `platform_settings` — setelan platform yang diubah super admin tanpa
     * deploy. Penghuni pertamanya `midtrans_finish_url`.
     *
     * Kode = default, DB = override: baris hanya ada untuk key yang
     * benar-benar ditimpa, dan menyimpan nilai yang sama dengan default
     * MENGHAPUS barisnya (`PlatformSettings::put()`). Tabel kosong adalah
     * keadaan production yang benar; tanpa aturan itu simpanan pertama
     * membekukan default hari ini ke DB, dan perubahan default di deploy
     * berikutnya tidak pernah sampai.
     *
     * Key-value, bukan satu baris berkolom: key yang sah dieja di
     * `PlatformSettings::KEYS`, dan validasinya per key. Kolom `key`
     * cuma string, jadi katalog itulah yang menolak salah ketik.
     */
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
