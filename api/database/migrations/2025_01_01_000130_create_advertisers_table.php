<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 7 (docs/phase4-progress.md §0.0b, ERD §8). Iklan
     * dikelola admin platform MANUAL: tabel ini mencatat siapa
     * pengiklannya, bukan siapa yang sudah membayar. NOL kolom
     * penagihan (harga, periode, invoice, paid_until) — dilarang
     * keputusan user 2026-12-10; penagihan terjadi di luar sistem.
     *
     * `contact` memuat data pribadi pengiklan (nama PIC, telepon,
     * email) — hanya dibaca resource ADMIN, tidak pernah resource publik.
     */
    public function up(): void
    {
        Schema::create('advertisers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->jsonb('contact')->nullable();
            // Pengiklan boleh sekaligus entitas Flo City, boleh bukan.
            $table->foreignId('entity_id')->nullable()->constrained('entities')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisers');
    }
};
