<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * `entity_members` dibuat (migration 000042) SEBELUM kontrak API ditulis
 * dan belum punya identifier publik. docs/api-contract.md §6 menyebut
 * `PUT/DELETE /api/entities/{ulid}/members/{memberUlid}/permissions` —
 * baris keanggotaan kini keluar ke JSON (daftar anggota), jadi butuh
 * identifier yang bukan primary key auto-increment (kontrak §3,
 * PRD §9.2 aturan 3). Migration terpisah, bukan ditambahkan ke
 * 000042, supaya migration lama yang sudah jalan di tim lain tidak
 * berubah bentuknya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_members', function (Blueprint $table) {
            $table->ulid('ulid')->nullable()->after('id');
        });

        // Backfill baris yang mungkin sudah ada sebelum kolom ini wajib.
        DB::table('entity_members')->whereNull('ulid')->orderBy('id')->each(function ($row) {
            DB::table('entity_members')->where('id', $row->id)->update(['ulid' => (string) Str::ulid()]);
        });

        Schema::table('entity_members', function (Blueprint $table) {
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('entity_members', function (Blueprint $table) {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
