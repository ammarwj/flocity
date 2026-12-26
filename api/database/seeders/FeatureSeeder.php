<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ERD §5 `features`. Feature key diturunkan harfiah dari PRD §2.1
 * (docs/phase2-progress.md Tahap 1) — kode mengenal `key`, bukan nama
 * paket. Daftar ini BUKAN final: admin menambah DAN mengubah fitur
 * lewat dashboard Tahap 3 (`FeatureController::update` — index, store,
 * update), tanpa deploy.
 *
 * Sama seperti `PlanSeeder` (temuan qa 2026-12-09): `name`, `type`,
 * `unit` SENGAJA TIDAK masuk kolom update upsert. Itu kolom milik
 * ADMIN — kalau admin mengganti label "Jumlah foto galeri" atau
 * menyesuaikan `unit`, deploy berikutnya yang menjalankan seeder ini
 * (mis. untuk menambah feature key baru) tidak boleh menimpanya balik.
 * `key` sendiri TETAP struktural: ia yang dibaca `FeatureResolver`,
 * bukan sesuatu yang admin ubah dari dashboard (mengganti key berarti
 * memutus hubungan ke `plan_features` yang sudah ada).
 *
 * Seeder ini TIDAK memangkas fitur yang admin tambahkan sendiri (beda
 * dari `PermissionSeeder` yang memang memangkas `role_permissions` —
 * mencabut feature yang sedang dipakai `plan_features` akan memutus
 * langganan berjalan).
 *
 * DB::table(), bukan Model — konsisten dengan CategorySeeder dan
 * PublicServiceCategorySeeder.
 */
class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $features = [
            ['key' => 'gallery_max_photos', 'name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto'],
            ['key' => 'full_description', 'name' => 'Deskripsi lengkap', 'type' => 'boolean', 'unit' => null],
            ['key' => 'contact_form', 'name' => 'Formulir kontak sederhana', 'type' => 'boolean', 'unit' => null],
            ['key' => 'basic_analytics', 'name' => 'Statistik kunjungan dasar', 'type' => 'boolean', 'unit' => null],
            ['key' => 'no_third_party_ads', 'name' => 'Tanpa iklan pihak ketiga', 'type' => 'boolean', 'unit' => null],
            ['key' => 'custom_cover', 'name' => 'Cover profil khusus', 'type' => 'boolean', 'unit' => null],
            ['key' => 'catalog', 'name' => 'Katalog produk atau layanan', 'type' => 'boolean', 'unit' => null],
            ['key' => 'custom_forms', 'name' => 'Jumlah formulir kustom', 'type' => 'limit', 'unit' => 'formulir'],
            ['key' => 'articles', 'name' => 'Artikel dan publikasi', 'type' => 'boolean', 'unit' => null],
            ['key' => 'advanced_analytics', 'name' => 'Statistik pengunjung lanjutan', 'type' => 'boolean', 'unit' => null],
            ['key' => 'custom_cta', 'name' => 'CTA khusus', 'type' => 'boolean', 'unit' => null],
            ['key' => 'business_card', 'name' => 'Kartu nama siap cetak', 'type' => 'boolean', 'unit' => null],
            ['key' => 'multi_category', 'name' => 'Jumlah kategori layanan', 'type' => 'limit', 'unit' => 'kategori'],
            ['key' => 'subpages', 'name' => 'Sub halaman profil', 'type' => 'boolean', 'unit' => null],
            ['key' => 'max_managers', 'name' => 'Jumlah admin pengelola', 'type' => 'limit', 'unit' => 'orang'],
            ['key' => 'promo_features', 'name' => 'Fitur promosi khusus', 'type' => 'boolean', 'unit' => null],
            ['key' => 'category_priority', 'name' => 'Prioritas penempatan kategori', 'type' => 'boolean', 'unit' => null],
            ['key' => 'priority_support', 'name' => 'Dukungan pengelolaan profil prioritas', 'type' => 'boolean', 'unit' => null],
            ['key' => 'sponsor_banners', 'name' => 'Banner sponsor', 'type' => 'limit', 'unit' => 'banner'],
            // Phase 4 Tahap 1 (docs/phase4-progress.md §0.3). Angka di
            // PlanSeeder adalah USULAN, belum keputusan produk — lihat
            // komentar di sana.
            ['key' => 'catalog_max_items', 'name' => 'Jumlah produk dan layanan katalog', 'type' => 'limit', 'unit' => 'item'],
            ['key' => 'articles_max', 'name' => 'Jumlah artikel', 'type' => 'limit', 'unit' => 'artikel'],
            ['key' => 'form_fields_max', 'name' => 'Jumlah field per formulir', 'type' => 'limit', 'unit' => 'field'],
            ['key' => 'analytics_history_days', 'name' => 'Periode riwayat statistik', 'type' => 'limit', 'unit' => 'hari'],
        ];

        $rows = array_map(
            fn (array $feature) => [
                'ulid' => (string) Str::ulid(),
                'key' => $feature['key'],
                'name' => $feature['name'],
                'type' => $feature['type'],
                'unit' => $feature['unit'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $features
        );

        // Upsert berkunci `key`. Baris baru diisi penuh. Baris yang
        // sudah ada: HANYA `updated_at` disentuh — `name`, `type`,
        // `unit`, `ulid` tidak masuk kolom update, supaya nilai yang
        // admin ubah dari dashboard Tahap 3 tidak ditimpa balik oleh
        // re-seed (pola yang sama dengan PlanSeeder, temuan qa
        // 2026-12-09).
        DB::table('features')->upsert(
            $rows,
            ['key'],
            ['updated_at']
        );
    }
}
