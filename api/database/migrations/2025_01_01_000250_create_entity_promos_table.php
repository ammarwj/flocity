<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `entity_promos`: satu banner promo per entitas (fitur paket
 * `promo_features`), tampil di profil publiknya sendiri. Bukan iklan:
 * tidak punya pengiklan, slot, atau label Sponsor.
 *
 * `starts_on`/`ends_on` tanggal, bukan jam: pemilik berpikir "sampai 31
 * Desember", dan hari itu ikut dihitung (zona `app.display_timezone`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_promos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->foreignId('media_file_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->string('title', 80);
            $table->string('url', 2048)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE entity_promos ADD CONSTRAINT entity_promos_dates_check CHECK (ends_on >= starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_promos');
    }
};
