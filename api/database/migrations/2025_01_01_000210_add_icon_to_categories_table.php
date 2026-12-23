<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ikon kategori direktori, diatur admin lewat dashboard (pola yang sama
 * dengan `public_service_categories.icon`). Nilainya nama ikon lucide
 * kebab-case; web memetakannya lewat `web/lib/icons.ts`, jadi kategori
 * baru mendapat ikon tanpa deploy dan tanpa map slug di kode.
 *
 * Backfill hanya mengisi baris yang ikonnya masih NULL: `CategorySeeder`
 * sengaja tidak menimpa baris yang sudah ada (perubahan admin), jadi nilai
 * awal untuk database yang sudah ter-seed hanya bisa datang dari sini.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private array $initialIcons = [
        'bisnis-dan-umkm' => 'store',
        'pendidikan' => 'graduation-cap',
        'perusahaan' => 'building-2',
        'organisasi-dan-komunitas' => 'users-round',
        'olahraga' => 'trophy',
        'pemerintahan' => 'landmark',
        'yayasan-dan-sosial' => 'hand-heart',
        'kesehatan' => 'stethoscope',
        'pariwisata' => 'tree-palm',
        'lainnya' => 'shapes',
    ];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('icon', 50)->nullable()->after('tint');
        });

        foreach ($this->initialIcons as $slug => $icon) {
            DB::table('categories')
                ->where('slug', $slug)
                ->whereNull('icon')
                ->update(['icon' => $icon]);
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn('icon');
        });
    }
};
