<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * docs/phase3-progress.md Tahap 3 — admin bisa menghapus layanan
     * dari dashboard. CLAUDE.md §9.2: "data transaksi tidak dihapus
     * sembarangan; pakai soft delete atau status". `entities` sudah
     * soft-delete (`Entity` memakai `SoftDeletes`) — ditiru di sini
     * supaya konsisten, bukan pola kedua untuk masalah yang sama.
     *
     * Hard delete TETAP terjadi kalau baris ini sendiri yang dihapus
     * manual dari database (bukan lewat API) — itu di luar kendali
     * aplikasi dan bukan concern migration ini.
     */
    public function up(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->dropSoftDeletesTz();
        });
    }
};
