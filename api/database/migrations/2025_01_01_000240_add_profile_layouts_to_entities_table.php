<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bentuk katalog dan artikel di profil publik, dipilih pengelola entitas:
 * `list` atau `grid`. Bawaannya `list`, jadi profil yang sudah ada tidak
 * berubah. Default konstan: PostgreSQL menambah kolom ini tanpa menulis
 * ulang tabel.
 */
return new class extends Migration
{
    private const COLUMNS = ['catalog_layout', 'article_layout'];

    public function up(): void
    {
        Schema::table('entities', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column) {
                $table->string($column, 10)->default('list');
            }
        });

        foreach (self::COLUMNS as $column) {
            DB::statement("ALTER TABLE entities ADD CONSTRAINT entities_{$column}_check CHECK ({$column} IN ('list', 'grid'))");
        }
    }

    public function down(): void
    {
        Schema::table('entities', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
