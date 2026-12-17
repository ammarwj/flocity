<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 7. "Boleh tayang" dijawab SATU tempat
     * (`Advertisement::scopeLive`) dari tanggal + status — tidak ada
     * boolean `is_active`/`is_live` di sini yang bisa basi.
     *
     * `status` hanya tiga nilai yang DITULIS orang (`draft`, `active`,
     * `paused`). ERD §8 juga menyebut `scheduled` dan `ended`; keduanya
     * SENGAJA tidak disimpan — keduanya diturunkan dari tanggal, dan
     * nilai tersimpan yang bisa berbeda dari tanggal adalah sumber
     * kebenaran kedua (iklan `ended` yang tanggalnya diperpanjang).
     *
     * NOL kolom penagihan — lihat migration advertisers.
     */
    public function up(): void
    {
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('advertiser_id')->constrained('advertisers')->restrictOnDelete();
            $table->string('title', 150);
            $table->foreignId('media_file_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->text('target_url')->nullable();
            $table->foreignId('target_entity_id')->nullable()->constrained('entities')->nullOnDelete();
            $table->string('placement', 30);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 20)->default('draft');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['status', 'starts_at', 'ends_at']);
            $table->index(['placement', 'status']);
            $table->index('advertiser_id');
        });

        DB::statement(
            'ALTER TABLE advertisements ADD CONSTRAINT advertisements_placement_check '.
            "CHECK (placement IN ('home','directory','profile'))"
        );
        DB::statement(
            'ALTER TABLE advertisements ADD CONSTRAINT advertisements_status_check '.
            "CHECK (status IN ('draft','active','paused'))"
        );
        DB::statement(
            'ALTER TABLE advertisements ADD CONSTRAINT advertisements_window_check '.
            'CHECK (ends_at > starts_at)'
        );
        // Tidak boleh dua tujuan. "Tepat satu" ditegakkan Form Request;
        // CHECK tidak boleh mewajibkan salah satunya karena
        // `target_entity_id ON DELETE SET NULL` bisa meninggalkan keduanya
        // kosong, dan itu tidak boleh menggagalkan penghapusan entitas.
        // Iklan tanpa tujuan tidak pernah lolos `scopeLive`.
        DB::statement(
            'ALTER TABLE advertisements ADD CONSTRAINT advertisements_target_check '.
            'CHECK (target_url IS NULL OR target_entity_id IS NULL)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
