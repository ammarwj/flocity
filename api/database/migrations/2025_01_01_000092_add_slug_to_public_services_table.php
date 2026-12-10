<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/phase3-progress.md §0.11, Perubahan ERD poin 4 — keputusan user
 * 2026-12-10: URL publik layanan `flocity.id/layanan/<slug>`, bukan
 * ULID. `NOT NULL UNIQUE` langsung karena `public_services` masih
 * KOSONG (tidak ada seeder baris layanan — PRD §5.6 melarang nomor
 * darurat karangan, lihat docblock `PublicServiceCategorySeeder`),
 * jadi tidak ada backfill yang dibutuhkan.
 *
 * Tabel arsip slug (`public_service_slugs`) ada di migration
 * TERPISAH (2025_01_01_000093) — koreksi tech-lead: rencana awal
 * menganggapnya tidak perlu karena tidak ada QR tercetak, tapi URL
 * layanan bisa beredar lewat spanduk/WhatsApp/stiker posko, sama
 * permanennya dengan QR entitas (docs/phase3-progress.md §0.11). ULID
 * tetap identifier endpoint admin; slug untuk URL publik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->string('slug')->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->dropColumn('slug');
        });
    }
};
