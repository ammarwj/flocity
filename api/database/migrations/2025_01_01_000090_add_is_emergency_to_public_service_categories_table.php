<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/phase3-progress.md §0.8 — "Emergency Directory" (PRD §13 modul 1)
 * butuh tahu kategori mana yang darurat. Kolom diatur ADMIN
 * (`PublicServiceCategorySeeder` mengisi nilai awal, admin bisa
 * mengubahnya lewat dashboard di tahap berikutnya), BUKAN daftar slug
 * hardcode di kode (CLAUDE.md "daftar paket, harga, kategori ... tidak
 * hardcode").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_service_categories', function (Blueprint $table): void {
            $table->boolean('is_emergency')->default(false)->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('public_service_categories', function (Blueprint $table): void {
            $table->dropColumn('is_emergency');
        });
    }
};
