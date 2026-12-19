<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Urutan dependensi FK: role dulu (permissions.role_permissions
        // butuh platform_roles & entity_roles), lalu region, category,
        // dan public service category — ketiganya tidak punya FK ke role
        // atau satu sama lain, aman dijalankan setelah role tanpa urutan
        // ketat di antara mereka.
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            RegionSeeder::class,
            CategorySeeder::class,
            PublicServiceCategorySeeder::class,
            // FAQ beranda — nol FK, jadi urutannya bebas. Hanya mengisi
            // tabel yang masih kosong (lihat FaqSeeder).
            FaqSeeder::class,
            // Phase 2 Tahap 1: feature dulu (plan_features butuh feature_id),
            // baru plan + plan_features (docs/phase2-progress.md Tahap 1).
            FeatureSeeder::class,
            PlanSeeder::class,
        ]);

        // Factory User sekarang memakai kolom `password_hash` sesuai
        // docs/erd.md §2. Data contoh entitas tidak dibuat di sini —
        // seeder ini hanya berisi data referensi yang dibutuhkan produksi.
    }
}
