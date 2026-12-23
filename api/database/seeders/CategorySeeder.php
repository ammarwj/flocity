<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ERD §3 `categories` — 10 kategori awal PRD §5.2. `tint` diambil dari
 * skill design-system §1 "Tint kategori" (Bisnis & UMKM dapat perlakuan
 * khusus: satu-satunya tile solid `#004AAD`, bukan pastel seperti yang
 * lain). `sort_order` mengikuti urutan penomoran PRD §5.2. DB::table(),
 * bukan Model.
 *
 * TEMUAN qa 2026-12-09 (sama pola dengan `PlanSeeder`): `Admin\CategoryController::update()`
 * mengizinkan admin mengubah `name`, `tint`, `sort_order`, `is_active`
 * (CLAUDE.md "daftar paket, harga, kategori, FAQ, dan nomor layanan
 * darurat tidak hardcode"). Seeder ini sebelumnya meng-upsert
 * KEEMPAT kolom itu setiap run — re-seed (mis. deploy yang menambah
 * kategori baru) akan menimpa balik perubahan admin. Diperbaiki:
 * hanya `updated_at` disentuh pada baris yang sudah ada; baris baru
 * tetap diisi penuh.
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $categories = [
            ['name' => 'Bisnis dan UMKM', 'tint' => '#004AAD', 'icon' => 'store', 'sort_order' => 1],
            ['name' => 'Pendidikan', 'tint' => '#E3F1FF', 'icon' => 'graduation-cap', 'sort_order' => 2],
            ['name' => 'Perusahaan', 'tint' => '#EAE4FA', 'icon' => 'building-2', 'sort_order' => 3],
            ['name' => 'Organisasi dan Komunitas', 'tint' => '#DDF3E6', 'icon' => 'users-round', 'sort_order' => 4],
            ['name' => 'Olahraga', 'tint' => '#FFF1D2', 'icon' => 'trophy', 'sort_order' => 5],
            ['name' => 'Pemerintahan', 'tint' => '#E3F1FF', 'icon' => 'landmark', 'sort_order' => 6],
            ['name' => 'Yayasan dan Sosial', 'tint' => '#FDE8EC', 'icon' => 'hand-heart', 'sort_order' => 7],
            ['name' => 'Kesehatan', 'tint' => '#FDE8EC', 'icon' => 'stethoscope', 'sort_order' => 8],
            ['name' => 'Pariwisata', 'tint' => '#DDF3E6', 'icon' => 'tree-palm', 'sort_order' => 9],
            ['name' => 'Lainnya', 'tint' => '#E3EDFA', 'icon' => 'shapes', 'sort_order' => 10],
        ];

        $rows = array_map(
            fn (array $category) => [
                'slug' => Str::slug($category['name']),
                'name' => $category['name'],
                'parent_id' => null,
                'tint' => $category['tint'],
                'icon' => $category['icon'],
                'sort_order' => $category['sort_order'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $categories
        );

        DB::table('categories')->upsert(
            $rows,
            ['slug'],
            ['updated_at']
        );
    }
}
