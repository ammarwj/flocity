<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 5, keputusan user 2026-12-10 (§0.0f): hapus kiriman
     * formulir adalah hak OWNER (kepemilikan), bukan izin. Permission
     * `entity.forms.submissions.delete` yang ter-seed di Tahap 1 tidak
     * punya pembaca — izin yang bisa diberikan owner tetapi tidak
     * berefek adalah UI yang berbohong.
     *
     * `PermissionSeeder` hanya `upsert` dan tidak menghapus baris
     * `permissions`, jadi di database yang SUDAH ter-seed (staging,
     * production) membuangnya dari seeder saja tidak cukup. Baris
     * `role_permissions` dan `entity_member_permissions` ikut hilang
     * lewat `ON DELETE CASCADE`.
     */
    public function up(): void
    {
        DB::table('permissions')->where('slug', 'entity.forms.submissions.delete')->delete();
    }

    public function down(): void
    {
        // Mengembalikan baris permission-nya saja. Pemberian lama
        // (role_permissions/override) sudah hilang dan memang tidak
        // dipulihkan: tidak ada pembaca yang menghormatinya.
        DB::table('permissions')->upsert([[
            'slug' => 'entity.forms.submissions.delete',
            'scope' => 'entity',
            'description' => 'Menghapus kiriman formulir (permintaan penghapusan UU PDP)',
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['slug'], ['scope', 'description', 'updated_at']);
    }
};
