<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entities`. Tidak ada `plan_id` di sini dan tidak akan pernah
     * ada — paket milik `subscriptions` (Phase 2), satu baris per entitas
     * (CLAUDE.md invarian "langganan milik entitas, bukan akun").
     */
    public function up(): void
    {
        Schema::create('entities', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->rawColumn('slug', 'CITEXT')->unique();
            $table->string('name');
            $table->foreignId('primary_category_id')->constrained('categories')->restrictOnDelete();
            $table->text('short_description')->nullable();
            $table->string('status')->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->timestampTz('deleted_at')->nullable();
        });

        DB::statement(
            'ALTER TABLE entities ADD CONSTRAINT entities_status_check '.
            "CHECK (status IN ('draft','published','unpublished','suspended'))"
        );

        // ERD §11 — index wajib sebelum data nyata masuk.
        DB::statement('CREATE INDEX entities_status_primary_category_id_index ON entities (status, primary_category_id)');
        DB::statement('CREATE INDEX entities_status_published_at_index ON entities (status, published_at DESC)');
        DB::statement('CREATE INDEX entities_fts_index ON entities USING GIN (to_tsvector(\'simple\', coalesce(name, \'\') || \' \' || coalesce(short_description, \'\')))');
        // Partial index: filter paling umum di direktori publik adalah status = 'published'.
        DB::statement("CREATE INDEX entities_published_primary_category_id_index ON entities (primary_category_id) WHERE status = 'published'");
    }

    public function down(): void
    {
        Schema::dropIfExists('entities');
    }
};
