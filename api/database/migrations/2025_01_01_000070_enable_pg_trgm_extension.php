<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * docs/api-contract.md §7 Search — PostgreSQL FTS config `simple` +
 * `pg_trgm` untuk toleransi salah ketik ringan. Extension terpisah dari
 * `citext` (migration 000001) karena baru dibutuhkan sejak kolom
 * `search_vector` ditambahkan (migration 000072), bukan sejak Phase 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
    }

    public function down(): void
    {
        // Aman di-drop di sini: index trigram yang memakainya (migration
        // 000072) sudah di-drop lebih dulu karena migrate:rollback
        // membalik urutan (000072 dibuat sesudah migration ini).
        DB::statement('DROP EXTENSION IF EXISTS pg_trgm');
    }
};
