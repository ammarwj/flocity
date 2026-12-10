<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ERD §7 `public_service_categories` — kategori layanan publik PRD §5.6.
 * HANYA mengisi kategori. TIDAK mengisi `public_services` (nomor telepon
 * darurat) — PRD §5.6 mewajibkan verifikasi sebelum publikasi, dan nomor
 * karangan di layanan darurat berbahaya. Baris `public_services` diisi
 * admin lewat dashboard (PRD §8.7), bukan seeder. DB::table(), bukan
 * Model.
 */
class PublicServiceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        /*
         * `is_emergency` — docs/phase3-progress.md §0.8. Lima kategori
         * darurat sesuai acceptance criteria Phase 3 ("Emergency
         * Directory"); sisanya bukan darurat. Admin boleh mengubahnya
         * lewat dashboard (tahap berikutnya) — nilai di sini hanya
         * keadaan AWAL.
         */
        $categories = [
            ['name' => 'Pemadam Kebakaran', 'icon' => 'flame', 'sort_order' => 1, 'is_emergency' => true],
            ['name' => 'Ambulans', 'icon' => 'ambulance', 'sort_order' => 2, 'is_emergency' => true],
            ['name' => 'Rumah Sakit', 'icon' => 'hospital', 'sort_order' => 3, 'is_emergency' => false],
            ['name' => 'Puskesmas', 'icon' => 'stethoscope', 'sort_order' => 4, 'is_emergency' => false],
            ['name' => 'Kepolisian', 'icon' => 'shield', 'sort_order' => 5, 'is_emergency' => true],
            ['name' => 'BPBD', 'icon' => 'alert-triangle', 'sort_order' => 6, 'is_emergency' => true],
            ['name' => 'SAR', 'icon' => 'life-buoy', 'sort_order' => 7, 'is_emergency' => true],
            ['name' => 'PLN', 'icon' => 'zap', 'sort_order' => 8, 'is_emergency' => false],
            ['name' => 'Instansi Pemerintah', 'icon' => 'landmark', 'sort_order' => 9, 'is_emergency' => false],
            ['name' => 'Layanan Publik Lainnya', 'icon' => 'more-horizontal', 'sort_order' => 10, 'is_emergency' => false],
        ];

        $rows = array_map(
            fn (array $category) => [
                'slug' => Str::slug($category['name']),
                'name' => $category['name'],
                'icon' => $category['icon'],
                'sort_order' => $category['sort_order'],
                'is_emergency' => $category['is_emergency'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $categories
        );

        /*
         * `is_emergency` WAJIB masuk daftar kolom yang di-update —
         * tanpa itu, re-run seeder di production (migrasi menambah
         * kolom baru) tidak pernah mengubah nilai existing (§0.8).
         */
        DB::table('public_service_categories')->upsert(
            $rows,
            ['slug'],
            ['name', 'icon', 'sort_order', 'is_emergency', 'updated_at']
        );
    }
}
