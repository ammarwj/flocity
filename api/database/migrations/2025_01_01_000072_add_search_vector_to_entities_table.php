<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * docs/api-contract.md §7 Search: "Kolom tsvector tersimpan dan
 * ter-generate (bukan dihitung per query), index GIN di atasnya."
 *
 * Migration 2025_01_01_000040 sudah punya index GIN di atas
 * `to_tsvector(...)` dihitung langsung di definisi index — PostgreSQL
 * memang bisa meng-index sebuah ekspresi tanpa kolom fisik, dan index
 * itu valid serta cepat dibaca. Tapi ia BUKAN kolom "tersimpan dan
 * ter-generate" seperti yang kontrak minta secara eksplisit, dan tidak
 * bisa digabung operator trigram (`%`) tanpa materialisasi. Migration
 * ini menambah kolom `search_vector tsvector GENERATED ALWAYS AS (...)
 * STORED` sungguhan, memindahkan index GIN ke kolom itu, dan index
 * pencarian mencakup nama KATEGORI (primary) sesuai kontrak §7 "yang
 * dicari: nama entitas, deskripsi singkat, nama kategori" — categories
 * tidak diikutkan ke generated column (tidak boleh subquery), jadi nama
 * kategori digabung di level APPLICATION QUERY (lihat SearchController)
 * dengan OR terhadap kolom ini; dicatat sebagai keputusan di laporan
 * tugas.
 *
 * Index GIN lama (`entities_fts_index`) di-drop karena duplikat —
 * meng-index ekspresi yang sama dua kali (satu di kolom generated, satu
 * langsung di ekspresi) membuang ruang dan memperlambat tulis tanpa
 * manfaat baca tambahan.
 *
 * `pg_trgm` index GIN terpisah untuk `name` memberi toleransi salah
 * ketik ringan (kontrak §7) lewat operator `%` / `similarity()` —
 * tsvector `simple` tanpa stemmer tidak menoleransi typo sama sekali.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS entities_fts_index');

        DB::statement(<<<'SQL'
            ALTER TABLE entities
            ADD COLUMN search_vector tsvector
            GENERATED ALWAYS AS (
                to_tsvector('simple', coalesce(name, '') || ' ' || coalesce(short_description, ''))
            ) STORED
        SQL);

        DB::statement('CREATE INDEX entities_search_vector_index ON entities USING GIN (search_vector)');
        DB::statement('CREATE INDEX entities_name_trgm_index ON entities USING GIN (name gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS entities_name_trgm_index');
        DB::statement('DROP INDEX IF EXISTS entities_search_vector_index');
        DB::statement('ALTER TABLE entities DROP COLUMN IF EXISTS search_vector');

        // Kembalikan index lama supaya rollback benar-benar simetris.
        DB::statement('CREATE INDEX entities_fts_index ON entities USING GIN (to_tsvector(\'simple\', coalesce(name, \'\') || \' \' || coalesce(short_description, \'\')))');
    }
};
