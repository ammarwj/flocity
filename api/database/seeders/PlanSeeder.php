<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ERD §5 `plans` + `plan_features`. Empat paket PRD §2.1, harga bulanan
 * harfiah dari §2.1. **Bukan daftar final** — admin mengubah paket,
 * harga, dan fitur lewat dashboard Tahap 3 tanpa deploy (PRD §2.2
 * aturan 4). Seeder ini idempotent, berkunci `slug`, dan TIDAK memangkas
 * paket yang admin tambahkan sendiri — beda dari PermissionSeeder yang
 * memang memangkas role_permissions; memangkas paket buatan admin di
 * sini akan memutus langganan entitas yang sedang berjalan di atasnya.
 *
 * `price_yearly` = 10× `price_monthly` (diskon setara dua bulan gratis)
 * — keputusan user 2026-12-09, menjawab docs/phase2-progress.md "Perlu
 * keputusan user" poin 6. Paket `free` tetap 0. Angka ini tetap bisa
 * diubah admin dari dashboard Tahap 3 tanpa deploy, sama seperti
 * `price_monthly` — bukan konstanta yang dikunci kode.
 *
 * `gallery_max_photos`: satu-satunya limit dengan angka eksplisit di
 * PRD §2.1 — Basic 10, Advance 30, Premium 100.
 *
 * Free = 3, keputusan user 2026-12-09. PRD §2.1 tidak menyebut galeri
 * di Free, dan bacaan harfiahnya (0) ternyata MENCABUT fitur yang sudah
 * dirilis: Phase 1 melepas upload galeri tanpa gate paket sama sekali
 * (`git show HEAD:api/app/Http/Controllers/Api/EntityMediaController.php`
 * — nol pemeriksaan limit), jadi setiap entitas Free hari ini bisa
 * mengunggah foto. Gate Tahap 2 dengan limit 0 akan menolak mereka
 * semua, dan profil Free yang kosong melawan PRD §19 poin 4 ("profil
 * Free tetap dapat ditemukan masyarakat") — profil tanpa satu pun foto
 * tidak menarik dibuka. PRD tidak menyebut galeri Free karena galeri
 * adalah PEMBEDA paket, bukan karena Free harus nol.
 *
 * Angka 3 ada di sini saja, bukan di `app/`, dan admin mengubahnya dari
 * dashboard Tahap 3 tanpa deploy.
 *
 * `custom_forms` dan `multi_category`: PRD §2.1.C/D menyebutnya
 * ("formulir kustom sederhana/lanjutan", "beberapa kategori layanan")
 * tanpa angka pasti. Diisi angka awal yang masuk akal (bukan ditebak
 * sembarang — dipilih kecil dan konservatif) karena nilainya memang
 * dirancang untuk diubah admin tanpa deploy; beda dengan harga, salah
 * satu angka ini berubah tidak mengubah tagihan yang sudah dibayar.
 *
 * `max_managers` SENGAJA TIDAK diberi baris `plan_features` di SATU
 * PUN paket. PRD §2.1.D menaruh "beberapa admin pengelola" di Premium,
 * tapi Phase 1 sudah merilis undangan anggota tanpa batas ke semua
 * entitas (docs/phase2-progress.md "Perlu keputusan user" poin 6) —
 * memasang angka di sini sekarang berarti menebak keputusan harga yang
 * belum dibuat user DAN diam-diam menyiapkan pencabutan fitur yang
 * sudah dipakai orang. Menunggu keputusan eksplisit sebelum baris ini
 * diisi (Tahap 2 tidak akan menegakkannya tanpa baris di sini, jadi
 * tidak ada perilaku yang berubah akibat seeder ini).
 *
 * Phase 4 Tahap 1 (docs/phase4-progress.md §0.3): `catalog_max_items`,
 * `articles_max`, `form_fields_max`, `analytics_history_days` —
 * ANGKA DI BAWAH ADALAH USULAN SEMENTARA `backend`, BUKAN KEPUTUSAN
 * PRODUK. Belum ada modul katalog/artikel/formulir/analitik yang
 * menegakkannya (Tahap 2–5), jadi nilai ini tidak mengubah perilaku
 * apa pun hari ini — begitu user menjawabnya, admin mengubah angkanya
 * lewat dashboard tanpa deploy, sama seperti fitur lain di sini.
 *
 * DB::table(), bukan Model.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $plans = [
            'free' => [
                'name' => 'Free',
                'description' => 'Profil dasar gratis, selamanya.',
                'price_monthly' => 0,
                'sort_order' => 1,
                'is_default' => true,
                'features' => [
                    'gallery_max_photos' => 3,
                ],
            ],
            'basic' => [
                'name' => 'Basic',
                'description' => 'Galeri, deskripsi lengkap, dan kontak WhatsApp.',
                'price_monthly' => 20000,
                'sort_order' => 2,
                'is_default' => false,
                'features' => [
                    'gallery_max_photos' => 10,
                    'full_description' => true,
                    'whatsapp_button' => true,
                    'contact_form' => true,
                    'basic_analytics' => true,
                    'no_third_party_ads' => true,
                    // Phase 4 Tahap 1 — usulan, lihat catatan di atas kelas.
                    // Basic TIDAK punya `custom_forms` maupun `form_fields_max`:
                    // formulir kustom adalah fitur berbayar (keputusan user
                    // 2026-12-17). `form_fields_max` dibuang karena angka tanpa
                    // formulir yang bisa dibuat tidak pernah terpakai.
                    'analytics_history_days' => 30,
                ],
            ],
            'advance' => [
                'name' => 'Advance',
                'description' => 'Katalog, artikel, dan analitik lanjutan.',
                'price_monthly' => 50000,
                'sort_order' => 3,
                'is_default' => false,
                'features' => [
                    'gallery_max_photos' => 30,
                    'full_description' => true,
                    'whatsapp_button' => true,
                    'contact_form' => true,
                    'basic_analytics' => true,
                    'no_third_party_ads' => true,
                    'custom_cover' => true,
                    'catalog' => true,
                    'custom_forms' => 1,
                    'articles' => true,
                    'advanced_analytics' => true,
                    'custom_cta' => true,
                    'multi_category' => 3,
                    'sponsor_banners' => 1,
                    // Phase 4 Tahap 1 — usulan, lihat catatan di atas kelas.
                    'catalog_max_items' => 20,
                    'articles_max' => 10,
                    'form_fields_max' => 10,
                    'analytics_history_days' => 90,
                ],
            ],
            'premium' => [
                'name' => 'Premium',
                'description' => 'Sub halaman, promosi khusus, dan prioritas kategori.',
                'price_monthly' => 100000,
                'sort_order' => 4,
                'is_default' => false,
                'features' => [
                    'gallery_max_photos' => 100,
                    'full_description' => true,
                    'whatsapp_button' => true,
                    'contact_form' => true,
                    'basic_analytics' => true,
                    'no_third_party_ads' => true,
                    'custom_cover' => true,
                    'catalog' => true,
                    'custom_forms' => 5,
                    'articles' => true,
                    'advanced_analytics' => true,
                    'custom_cta' => true,
                    'multi_category' => 5,
                    'sponsor_banners' => 3,
                    'subpages' => true,
                    'promo_features' => true,
                    'category_priority' => true,
                    'priority_support' => true,
                    // Phase 4 Tahap 1 — usulan, lihat catatan di atas kelas.
                    'catalog_max_items' => 100,
                    'articles_max' => 50,
                    'form_fields_max' => 30,
                    'analytics_history_days' => 365,
                ],
            ],
        ];

        $rows = [];
        foreach ($plans as $slug => $plan) {
            $rows[] = [
                'ulid' => (string) Str::ulid(),
                'slug' => $slug,
                'name' => $plan['name'],
                'description' => $plan['description'],
                'price_monthly' => $plan['price_monthly'],
                // 10× bulanan, keputusan user 2026-12-09. Free tetap 0
                // karena 0 × 10 = 0 — tidak perlu pengecualian khusus.
                'price_yearly' => $plan['price_monthly'] * 10,
                'is_active' => true,
                'is_default' => $plan['is_default'],
                'sort_order' => $plan['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Upsert berkunci `slug`. Baris BARU diisi penuh (array $rows di
        // atas punya semua kolom). Baris yang SUDAH ADA hanya kolom
        // STRUKTURAL yang ditimpa — `is_default`, supaya re-seed tetap
        // konsisten dengan definisi di atas tanpa melanggar partial
        // unique index (tepat satu baris true).
        //
        // `name`, `description`, `price_monthly`, `price_yearly`,
        // `sort_order`, `is_active` SENGAJA TIDAK masuk kolom update:
        // itu kolom milik ADMIN (CLAUDE.md "tidak ada nama paket di
        // dalam kode" — paket, harga, fitur dikelola admin lewat
        // dashboard). Re-seed (mis. deploy yang menambah paket baru)
        // tidak boleh menimpa balik harga yang admin ubah dari
        // dashboard Tahap 3 — temuan qa 2026-12-09,
        // `PlanFeatureSchemaTest::test_seeder_rerun_does_not_overwrite_admin_edited_plan_fields`.
        // `ulid` juga tidak masuk — baris lama menyimpan ulid aslinya.
        DB::table('plans')->upsert(
            $rows,
            ['slug'],
            ['is_default', 'updated_at']
        );

        $planIds = DB::table('plans')->pluck('id', 'slug');
        $featureIds = DB::table('features')->pluck('id', 'key');

        $pivotRows = [];
        foreach ($plans as $slug => $plan) {
            if (! isset($planIds[$slug])) {
                continue;
            }

            foreach ($plan['features'] as $featureKey => $value) {
                if (! isset($featureIds[$featureKey])) {
                    continue;
                }

                $pivotRows[] = [
                    'plan_id' => $planIds[$slug],
                    'feature_id' => $featureIds[$featureKey],
                    'value' => is_int($value) ? $value : null,
                    'enabled' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($pivotRows !== []) {
            // `value` dan `enabled` TIDAK ikut ditimpa — keduanya justru
            // yang paling sering admin ubah dari dashboard Tahap 3
            // ("batas dikelola admin tanpa deploy", CLAUDE.md). Baris
            // BARU tetap dapat nilai penuh karena upsert mengisi semua
            // kolom saat INSERT; daftar di argumen ketiga hanya berlaku
            // saat baris sudah ada. Pola sama dengan `plans` di atas.
            //
            // Konsekuensinya: mengubah angka di seeder ini tidak
            // mengubah database yang sudah ter-seed. Butuh
            // `migrate:fresh --seed`, atau diubah lewat dashboard.
            DB::table('plan_features')->upsert(
                $pivotRows,
                ['plan_id', 'feature_id'],
                ['updated_at']
            );
        }
    }
}
