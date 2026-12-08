<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ERD §2 — `platform_roles` dan `entity_roles` adalah dua tabel terpisah
 * meski bentuknya identik (CLAUDE.md: "role platform dan role entitas
 * adalah dua sumbu terpisah").
 *
 * Keputusan user 2026-12-08: role dipangkas jadi DUA di tiap sumbu, dan
 * pembedaan wewenang pindah ke izin per-anggota.
 *
 *   platform: super_admin, admin   (PRD §3.1 diperbarui)
 *   entitas:  owner,       admin   (PRD §3.2 diperbarui)
 *
 * `content_operator` dan `verification_officer` TIDAK lagi role. Keduanya
 * sekarang admin platform dengan permission berbeda, diberikan super
 * admin lewat `user_platform_permissions`. Begitu pula `editor` dan
 * `operator` entitas: admin entitas dengan permission berbeda, diberikan
 * owner lewat `entity_member_permissions`.
 *
 * Alasannya: "admin untuk konten" dan "admin untuk verifikasi" adalah
 * orang yang sama dengan wewenang berbeda, bukan jabatan berbeda. Satu
 * role per kombinasi wewenang berarti role baru setiap kali wewenang
 * baru muncul — dan role baru butuh deploy, sedangkan permission tidak.
 *
 * `is_system` = true menandai keempatnya tidak boleh dihapus admin.
 *
 * DB::table(), bukan Model.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $platformRoles = [
            [
                'slug' => 'super_admin',
                'name' => 'Super Admin',
                'description' => 'Akses penuh ke seluruh platform, termasuk memberi dan mencabut izin admin.',
            ],
            [
                'slug' => 'admin',
                'name' => 'Admin',
                'description' => 'Wewenangnya ditentukan izin yang diberikan Super Admin, bukan oleh role ini.',
            ],
        ];

        $entityRoles = [
            [
                'slug' => 'owner',
                'name' => 'Owner',
                'description' => 'Pemilik entitas. Kendali penuh, dan satu-satunya yang mengatur izin admin.',
            ],
            /*
             * Dinamai `operator`, BUKAN `admin`. Keputusan user
             * 2026-12-08: nama "admin" di sumbu entitas tertukar arti
             * dengan admin platform. CLAUDE.md sudah menandai tabrakan
             * nama itu sebagai sumber bug ("keduanya kebetulan punya nilai
             * bernama admin") — sekarang tabrakannya tidak ada lagi.
             */
            [
                'slug' => 'operator',
                'name' => 'Operator',
                'description' => 'Pengelola entitas. Wewenangnya ditentukan izin yang diberikan Owner, bukan oleh role ini.',
            ],
        ];

        $this->upsertRoles('platform_roles', $platformRoles, $now);
        $this->upsertRoles('entity_roles', $entityRoles, $now);

        /*
         * Role yang dihapus keputusan 2026-12-08. Seeder idempotent harus
         * ikut membereskan baris lama, kalau tidak database yang pernah
         * di-seed versi sebelumnya akan menyimpan empat role platform
         * selamanya — dan gate yang dicabut tetap hidup di sana.
         *
         * TIDAK menghapus role yang masih dipakai: memutus
         * `users.platform_role_id` akan mengunci orang dari dashboard,
         * dan melepas anggota dari entitasnya. Baris yang masih terpakai
         * dibiarkan dan dilaporkan supaya dimigrasikan sadar, bukan
         * dihapus diam-diam.
         */
        $this->pruneRemovedRoles(
            'platform_roles',
            ['content_operator', 'verification_officer'],
            fn (array $ids) => DB::table('users')->whereIn('platform_role_id', $ids)->count()
        );

        /*
         * `operator` TIDAK di-prune — ia sekarang role yang dipakai,
         * menggantikan nama `admin` di sumbu entitas. Yang dihapus
         * `editor` dan `admin`.
         */
        $this->pruneRemovedRoles(
            'entity_roles',
            ['editor', 'admin'],
            fn (array $ids) => DB::table('entity_members')->whereIn('entity_role_id', $ids)->count()
        );
    }

    /**
     * @param  array<int, string>  $slugs
     * @param  callable(array<int, int>): int  $usageCount
     */
    private function pruneRemovedRoles(string $table, array $slugs, callable $usageCount): void
    {
        $ids = DB::table($table)->whereIn('slug', $slugs)->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        $inUse = $usageCount($ids);

        if ($inUse > 0) {
            $this->command?->warn(
                "[$table] {$inUse} baris masih memakai role lama (".implode(', ', $slugs).'). '.
                'Role TIDAK dihapus. Pindahkan ke role `admin` + izin per-anggota lebih dulu.'
            );

            return;
        }

        DB::table('role_permissions')
            ->whereIn('role_id', $ids)
            ->where('role_scope', $table === 'platform_roles' ? 'platform' : 'entity')
            ->delete();

        DB::table($table)->whereIn('id', $ids)->delete();
    }

    /**
     * @param  array<int, array<string, string>>  $roles
     */
    private function upsertRoles(string $table, array $roles, \DateTimeInterface $now): void
    {
        $rows = array_map(
            fn (array $role) => [
                ...$role,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $roles
        );

        DB::table($table)->upsert(
            $rows,
            ['slug'],
            ['name', 'description', 'is_system', 'updated_at']
        );
    }
}
