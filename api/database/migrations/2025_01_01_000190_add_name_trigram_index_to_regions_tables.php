<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pencarian nama wilayah di `GET /api/admin/regions/{level}?q=` memakai
 * `ILIKE '%q%'`, yang tidak bisa memakai index btree. `villages` berisi
 * ~84 ribu baris, jadi tanpa index ini setiap ketikan adalah seq scan.
 * GIN `gin_trgm_ops` (extension dari migration 000070) melayani `ILIKE`
 * dengan wildcard di depan.
 *
 * Risiko production: `CREATE INDEX` mengunci tulis tabelnya selama
 * dibuat. Tabel wilayah hanya ditulis seeder dan rename admin, dan pada
 * ~84 ribu baris pembuatannya berlangsung dalam hitungan detik. Mundur:
 * `migrate:rollback` menghapus keempat index tanpa menyentuh data.
 */
return new class extends Migration
{
    private const TABLES = ['provinces', 'regencies', 'districts', 'villages'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$table}_name_trgm_index ON {$table} USING gin (name gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("DROP INDEX IF EXISTS {$table}_name_trgm_index");
        }
    }
};
