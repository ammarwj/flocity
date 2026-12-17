<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 3 — artikel & publikasi entitas
     * (docs/phase4-progress.md "Tahap 3", ERD perubahan 2).
     *
     * `slug CITEXT`: ini PostgreSQL, bukan MySQL — pencarian/unique
     * case-insensitive tanpa `LOWER()` manual di tiap query (CLAUDE.md
     * "Data & migration — PostgreSQL").
     *
     * `cover_media_id` → `media_files` SET NULL: cover artikel BOLEH
     * kosong, dan menghapus berkas media tidak pernah menghapus baris
     * artikelnya.
     *
     * NOL `search_vector`, NOL index GIN/trigram di tabel ini —
     * keputusan user 2026-12-10 (§0.0e): artikel TIDAK masuk pencarian
     * internal Flo City. Pencarian tetap hanya `entities.search_vector`
     * (lihat `Entity::scopeMatching()`), tidak disentuh sama sekali oleh
     * migration ini.
     *
     * Index `(entity_id, status, published_at DESC)` untuk dashboard
     * (daftar seluruh artikel entitas, draft+published, terbaru dulu).
     * Partial index `(entity_id, published_at DESC) WHERE status =
     * 'published'` untuk jalur publik — jauh lebih kecil dari index
     * penuh karena draft tidak pernah dibaca pengunjung anonim.
     *
     * Soft delete (`deleted_at`): artikel adalah konten, bukan data
     * transaksi finansial, tapi tetap ikut pola "data tidak dihapus
     * sembarangan" (CLAUDE.md §9.2 aturan 6) — penghapusan bisa
     * dipulihkan sebelum purge permanen di tahap mendatang.
     */
    public function up(): void
    {
        Schema::create('entity_articles', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->rawColumn('slug', 'CITEXT');
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->text('body');
            $table->foreignId('cover_media_id')->nullable()->constrained('media_files')->nullOnDelete();
            $table->string('status')->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestampsTz();
            $table->timestampTz('deleted_at')->nullable();

            $table->unique(['entity_id', 'slug']);
            $table->index(['entity_id', 'status', 'published_at']);
        });

        DB::statement(
            'ALTER TABLE entity_articles ADD CONSTRAINT entity_articles_status_check '.
            "CHECK (status IN ('draft','published'))"
        );

        DB::statement(
            'CREATE INDEX entity_articles_published_entity_idx ON entity_articles (entity_id, published_at DESC) '.
            "WHERE status = 'published'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_articles');
    }
};
