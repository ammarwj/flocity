<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 2. Gambar item katalog bertipe `service` dibedakan
     * dari gambar `product` yang sudah ada di CHECK constraint sejak
     * migration 000047 — menambah `'service'` ke daftar yang diizinkan.
     * Migration BARU (drop + recreate), bukan mengedit migration lama
     * yang sudah pernah `migrate` di lingkungan lain.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE entity_media DROP CONSTRAINT entity_media_collection_check');

        DB::statement(
            'ALTER TABLE entity_media ADD CONSTRAINT entity_media_collection_check '.
            "CHECK (collection IN ('logo','cover','gallery','product','article','service'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE entity_media DROP CONSTRAINT entity_media_collection_check');

        DB::statement(
            'ALTER TABLE entity_media ADD CONSTRAINT entity_media_collection_check '.
            "CHECK (collection IN ('logo','cover','gallery','product','article'))"
        );
    }
};
