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

        $categories = [
            ['name' => 'Pemadam Kebakaran', 'icon' => 'flame', 'sort_order' => 1],
            ['name' => 'Ambulans', 'icon' => 'ambulance', 'sort_order' => 2],
            ['name' => 'Rumah Sakit', 'icon' => 'hospital', 'sort_order' => 3],
            ['name' => 'Puskesmas', 'icon' => 'stethoscope', 'sort_order' => 4],
            ['name' => 'Kepolisian', 'icon' => 'shield', 'sort_order' => 5],
            ['name' => 'BPBD', 'icon' => 'alert-triangle', 'sort_order' => 6],
            ['name' => 'SAR', 'icon' => 'life-buoy', 'sort_order' => 7],
            ['name' => 'PLN', 'icon' => 'zap', 'sort_order' => 8],
            ['name' => 'Instansi Pemerintah', 'icon' => 'landmark', 'sort_order' => 9],
            ['name' => 'Layanan Publik Lainnya', 'icon' => 'more-horizontal', 'sort_order' => 10],
        ];

        $rows = array_map(
            fn (array $category) => [
                'slug' => Str::slug($category['name']),
                'name' => $category['name'],
                'icon' => $category['icon'],
                'sort_order' => $category['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $categories
        );

        DB::table('public_service_categories')->upsert(
            $rows,
            ['slug'],
            ['name', 'icon', 'sort_order', 'updated_at']
        );
    }
}
