<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_details` — kolom profil yang hanya terisi pada
     * paket berbayar. Tabel kedua, bukan kolom NULL di `entities`:
     * `entities` dibaca di setiap halaman direktori, `entity_details`
     * hampir tidak pernah ikut.
     */
    public function up(): void
    {
        Schema::create('entity_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->text('description_long')->nullable();
            $table->foreignId('cover_media_id')->nullable()
                ->constrained('media_files')->nullOnDelete();
            $table->jsonb('operating_hours')->nullable();
            $table->jsonb('custom_cta')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_details');
    }
};
