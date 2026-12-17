<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 2 (docs/phase4-progress.md "Tahap 2 — Katalog
     * produk & layanan"). Satu tabel untuk produk DAN layanan,
     * dibedakan `type` — satu feature key (`catalog`/`catalog_max_items`)
     * dan satu permission (`entity.catalog.manage`) menjawab keduanya
     * (§ERD perubahan 1).
     *
     * NOL TRANSAKSI (PRD §17): `price` hanya tampil, tidak ada kolom
     * stok/keranjang/status pembelian di sini dan tidak akan pernah
     * ada — katalog adalah katalog, bukan marketplace.
     */
    public function up(): void
    {
        Schema::create('entity_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('type');
            $table->string('name');
            $table->text('description')->nullable();
            $table->bigInteger('price')->nullable();
            $table->string('price_note')->nullable();
            $table->boolean('is_available')->default(true);
            $table->jsonb('cta')->nullable();
            $table->foreignId('media_file_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['entity_id', 'type', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE entity_catalog_items ADD CONSTRAINT entity_catalog_items_type_check '.
            "CHECK (type IN ('product','service'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_catalog_items');
    }
};
