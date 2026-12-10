<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * docs/phase3-progress.md §0.6, Perubahan ERD poin 2+3. Sama pola
 * dengan `entities` (migration 2025_01_01_000072): kolom
 * `tsvector GENERATED ALWAYS ... STORED` sungguhan, index GIN di
 * atasnya, config `simple` (Indonesia tidak punya stemmer bawaan).
 * Nama kategori TIDAK masuk kolom generated (ia di tabel lain;
 * generated column tidak boleh berisi subquery) — dirangkai di level
 * query lewat `orWhereHas` (lihat `PublicService::scopeMatching()`).
 *
 * `pg_trgm` sudah terpasang sejak migration 2025_01_01_000070 — tidak
 * ada extension baru (keputusan user 2026-12-10: image Docker postgres
 * tidak diubah).
 *
 * Index wilayah partial: query publik SELALU tersaring `is_published`,
 * jadi baris draft tidak perlu ikut diindeks (docs/phase3-progress.md
 * Perubahan ERD poin 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE public_services
            ADD COLUMN search_vector tsvector
            GENERATED ALWAYS AS (
                to_tsvector('simple', coalesce(name, '') || ' ' || coalesce(description, '') || ' ' || coalesce(address, ''))
            ) STORED
        SQL);

        DB::statement('CREATE INDEX public_services_search_vector_index ON public_services USING GIN (search_vector)');
        DB::statement('CREATE INDEX public_services_name_trgm_index ON public_services USING GIN (name gin_trgm_ops)');
        DB::statement('CREATE INDEX public_services_region_published_index ON public_services (province_id, regency_id, district_id) WHERE is_published = true');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS public_services_region_published_index');
        DB::statement('DROP INDEX IF EXISTS public_services_name_trgm_index');
        DB::statement('DROP INDEX IF EXISTS public_services_search_vector_index');
        DB::statement('ALTER TABLE public_services DROP COLUMN IF EXISTS search_vector');
    }
};
