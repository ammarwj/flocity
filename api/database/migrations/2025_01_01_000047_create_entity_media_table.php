<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_media` — satu tabel untuk semua lampiran gambar
     * milik entitas (logo, cover, gallery, product, article), dibedakan
     * `collection`. Batas jumlah foto ditegakkan aplikasi dari
     * plan_features, BUKAN constraint database (limitnya dinamis per
     * paket, Phase 2).
     */
    public function up(): void
    {
        Schema::create('entity_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('media_file_id')->constrained('media_files')->restrictOnDelete();
            $table->string('collection');
            $table->text('caption')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['entity_id', 'collection']);
        });

        DB::statement(
            'ALTER TABLE entity_media ADD CONSTRAINT entity_media_collection_check '.
            "CHECK (collection IN ('logo','cover','gallery','product','article'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_media');
    }
};
