<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ERD §2 — `permissions` (kolom `scope`) + `role_permissions` (kolom
 * `role_scope`). Permission ber-scope 'entity' TIDAK dilekatkan ke role
 * platform, dan sebaliknya — itu alasan `role_scope` ada di pivot.
 *
 * Daftar permission diturunkan dari:
 * - PRD §8 (Admin Dashboard: §8.2 user, §8.3 entity, §8.4 verification,
 *   §8.5 plan, §8.6 payment, §8.7 public services, §8.8 advertising)
 *   → scope 'platform', dipasangkan ke `platform_roles`.
 * - PRD §6 (Entity Dashboard: §6.4 profile, §6.5 gallery, §6.6
 *   product/service, §6.7 article, §6.8 form, §6.9 QR code,
 *   §6.10 analytics) → scope 'entity', dipasangkan ke `entity_roles`.
 *
 * Pembagian wewenang antar role platform mengikuti deskripsi role di
 * PRD §3.1 secara harfiah:
 * - super_admin  "Akses penuh seluruh sistem"            → semua
 * - admin        "Pengelolaan operasional platform"      → operasional saja
 * - content_operator "Mengelola direktori dan informasi publik"
 * - verification_officer "Memeriksa dan memverifikasi entitas"
 *
 * Tiga konsekuensi yang mengikat, masing-masing dari pasal lain:
 * 1. §5.6 — layanan darurat wajib terverifikasi SEBELUM dipublikasikan.
 *    Maka `public_services.publish` terpisah dari `public_services.manage`
 *    dan hanya dipegang verification_officer + super_admin. Content
 *    operator boleh menyusun datanya, tidak menerbitkannya.
 * 2. §3.1 — memberi/mencabut role platform bukan "operasional", ia bagian
 *    dari "akses penuh seluruh sistem". Maka `users.platform_role.manage`
 *    terpisah dari `users.manage` dan hanya milik super_admin.
 * 3. §8.6 — refund butuh "prosedur yang sesuai" yang belum ada. Sampai
 *    prosedurnya ditetapkan, `payments.manage` hanya super_admin.
 *
 * Granularitas slug di bawah adalah keputusan dekomposisi kode; PRD tidak
 * menetapkannya dan tidak perlu.
 *
 * LINGKUP: hanya modul Phase 1 (CLAUDE.md §"Checklist implementasi").
 * Permission untuk plan, payment, refund, advertising, article, form,
 * product, dan analytics SENGAJA belum ada di sini — modulnya belum
 * ditulis, jadi pembagian wewenangnya cuma bisa ditebak, dan tebakan itu
 * akan direview ulang nanti. Ia ditambahkan oleh seeder fase masing-masing
 * saat modulnya mendarat. Seeder ini idempotent dan memangkas baris
 * `role_permissions` yang tidak lagi ada di map, jadi menambah nanti aman.
 *
 * DB::table(), bukan Model.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $platformPermissions = [
            'users.view' => 'Melihat daftar dan detail pengguna',
            'users.manage' => 'Mengubah status akun pengguna',
            // Keputusan user 2026-12-23: super admin menambah akun dari
            // /admin/pengguna. SENGAJA TIDAK masuk lantai role `admin`
            // (pola `ads.*`, `faqs.manage`, `discount_codes.manage`):
            // sesudah deploy hanya super admin sampai diberikan per-anggota.
            // Memberi role platform SAAT membuat akun tetap butuh
            // `UserPolicy::managePlatformRole` (super admin murni), jadi
            // admin yang diberi izin ini hanya membuat akun biasa.
            'users.create' => 'Membuat akun pengguna baru dari dashboard admin',
            'users.platform_role.manage' => 'Memberi dan mencabut role platform pengguna (PRD §3.1 — akses penuh sistem)',
            // Keputusan user 2026-12-23. Sama seperti di atas: hanya super
            // admin, tidak bisa diberikan per-anggota
            // (PermissionOverrideService::NON_DELEGABLE_PLATFORM), dan
            // UserPolicy::impersonate() tetap memeriksa role-nya juga.
            'users.impersonate' => 'Masuk sebagai pengguna lain tanpa kata sandinya, untuk membantu dan memeriksa',
            'entities.view' => 'Melihat seluruh entitas dan detail profilnya',
            'entities.manage' => 'Mengubah status publikasi, menonaktifkan profil entitas',
            'categories.manage' => 'Mengelola kategori entitas',
            'regions.manage' => 'Mengelola data wilayah (provinsi, kabupaten, kecamatan, desa)',
            'verifications.manage' => 'Memeriksa dokumen dan memutuskan status verifikasi entitas',
            'audit_logs.view' => 'Melihat audit log platform',
            // Dua slug berikut sudah dibaca PublicServicePolicy, jadi bukan
            // tebakan fase depan. Dipisah karena PRD §5.6.
            'public_services.manage' => 'Menyusun dan mengubah data layanan publik, kategori, kontak, dan lokasi',
            'public_services.publish' => 'Menerbitkan layanan publik sesudah terverifikasi (PRD §5.6)',
            // Phase 2 Tahap 1 (docs/phase2-progress.md §"Berkas diubah").
            // `payments.manage` TETAP tidak di-seed — refund belum punya
            // prosedur (PRD §8.6, ERD §14 poin 7 masih terbuka).
            'plans.view' => 'Melihat daftar paket, fitur, dan batas',
            'plans.manage' => 'Mengubah paket, harga, fitur, dan batas (PRD §2.2 aturan 4)',
            // Phase 2 Tahap 4. HANYA baca — PRD §8.6 melarang admin
            // mengubah `pending` jadi `paid` tanpa bukti sah, jadi tidak
            // ada permission tulis di sini dan `payments.manage` TETAP
            // tidak di-seed ke role mana pun (ERD §14 poin 7, alur
            // refund masih terbuka).
            'payments.view' => 'Melihat transaksi pembayaran seluruh entitas (PRD §8.6)',
            // Phase 4 Tahap 1 (docs/phase4-progress.md §0.3, PRD §8.8).
            // SENGAJA TIDAK masuk lantai role `admin` di bawah — super
            // admin memberikannya per-anggota lewat
            // `user_platform_permissions`, sama seperti `public_services.*`
            // sebelumnya. `manage` (CRUD pengiklan & iklan) dan `publish`
            // (mengubah status iklan jadi tayang) dipisah karena penerbit
            // menentukan apa yang dilihat seluruh pengunjung.
            'ads.manage' => 'Mengelola pengiklan dan iklan (PRD §8.8)',
            'ads.publish' => 'Mengubah status iklan jadi tayang (PRD §8.8)',
            // FAQ beranda (PRD §8.7). SENGAJA TIDAK masuk lantai role
            // `admin` di bawah, pola yang sama dengan `ads.*` dan
            // `public_services.*`: jawaban FAQ adalah pernyataan resmi
            // platform yang dibaca setiap pengunjung anonim — "apakah
            // Terverifikasi bisa dibeli?" dijawab di sana — jadi
            // penulisnya dipilih super admin per-anggota lewat
            // `user_platform_permissions`, bukan didapat otomatis oleh
            // setiap akun admin baru.
            //
            // Konsekuensi yang mengikat: sesudah deploy HANYA super
            // admin yang bisa mengelola FAQ sampai izinnya diberikan,
            // dan gejalanya "halaman menolak", bukan error.
            'faqs.manage' => 'Mengelola pertanyaan dan jawaban FAQ beranda (PRD §8.7)',
            // Media sosial dan kontak di footer setiap halaman publik. Pola
            // `faqs.manage`: SENGAJA TIDAK di lantai role `admin`, karena
            // nomor dan akun di sana adalah kanal resmi Flocity yang
            // dihubungi warga. Sesudah deploy hanya super admin sampai
            // izinnya diberikan per-anggota.
            'footer_links.manage' => 'Mengelola media sosial, kontak, dan tautan di footer situs',
            // Kode diskon checkout paket (keputusan user 2026-12-23).
            // SENGAJA TIDAK masuk lantai role `admin`: potongan harga adalah
            // keputusan harga, jadi sesudah deploy hanya super admin sampai
            // izinnya diberikan per-anggota (pola `ads.*`, `faqs.manage`).
            'discount_codes.manage' => 'Membuat dan mengubah kode diskon checkout paket',
        ];

        $entityPermissions = [
            'entity.profile.manage' => 'Mengubah nama, deskripsi, logo, cover, kontak, alamat, media sosial, jam operasional',
            'entity.publish' => 'Mengatur status publikasi profil entitas',
            'entity.gallery.manage' => 'Mengunggah, menghapus, mengubah keterangan dan urutan foto',
            'entity.members.manage' => 'Mengelola anggota dan role pengelola entitas',
            'entity.qrcode.view' => 'Melihat dan mengunduh QR Code entitas',
            // Phase 2 Tahap 4. Lantai role `owner` (otomatis dari
            // `array_keys($entityPermissions)` di `$entityRoleMap`);
            // operator TIDAK mendapatkannya kecuali owner memberinya
            // satu per satu lewat `entity_member_permissions` —
            // membelanjakan uang entitas bukan wewenang yang pantas
            // ikut otomatis dengan "boleh mengelola konten".
            'entity.subscription.manage' => 'Membeli dan mengelola langganan paket entitas',
            // Phase 4 Tahap 1 (docs/phase4-progress.md §0.3). Lantai
            // `owner` otomatis (array_keys di bawah); lantai `operator`
            // TIDAK disentuh — tetap hanya `entity.qrcode.view` sampai
            // owner memberi izin satu per satu. `manage`/`publish`
            // artikel dan `manage`/`submissions.view`
            // formulir sengaja dipisah granular (lihat komentar di CLAUDE.md
            // dan progress doc): penyusun, penerbit, dan pembaca data
            // pribadi pengirim adalah tiga wewenang berbeda.
            'entity.catalog.manage' => 'Menambah, mengubah, menghapus produk dan layanan katalog',
            'entity.articles.manage' => 'Menulis dan mengubah artikel, termasuk draft',
            'entity.articles.publish' => 'Mengubah status artikel menjadi published',
            'entity.forms.manage' => 'Merancang formulir dan field-nya',
            'entity.forms.submissions.view' => 'Membaca data pengirim formulir (data pribadi, PRD §11.4)',
            // `entity.forms.submissions.delete` DIBUANG (Tahap 5, §0.0f): hapus
            // kiriman adalah hak OWNER (kepemilikan, pola EntityPolicy::delete),
            // bukan izin — izin tanpa efek adalah UI yang berbohong.
            // Baris di DB yang sudah ter-seed dibuang migration 000100.
            'entity.analytics.view' => 'Membuka statistik entitas',
        ];

        $this->upsertPermissions('platform', $platformPermissions, $now);
        $this->upsertPermissions('entity', $entityPermissions, $now);

        $permissionIds = DB::table('permissions')->pluck('id', 'slug');
        $platformRoleIds = DB::table('platform_roles')->pluck('id', 'slug');
        $entityRoleIds = DB::table('entity_roles')->pluck('id', 'slug');

        $platformRoleMap = [
            'super_admin' => array_keys($platformPermissions),
            /*
             * Admin platform mulai dengan LANTAI, bukan dengan wewenang
             * penuh: cukup untuk membuka dashboard dan melihat, tidak
             * cukup untuk mengubah apa pun yang penting.
             *
             * Wewenang sisanya diberikan super admin satu per satu lewat
             * `user_platform_permissions` — "admin konten" dapat
             * `categories.manage` + `public_services.manage`, "admin
             * verifikasi" dapat `verifications.manage` +
             * `public_services.publish`. Keduanya role `admin` yang sama.
             *
             * Lantai dipilih sempit dengan sengaja. Admin baru yang
             * langsung bisa menonaktifkan entitas berarti setiap akun
             * admin adalah akun berisiko penuh sejak dibuat, dan izin
             * per-anggota jadi hiasan.
             *
             * `users.platform_role.manage` TIDAK pernah bisa diberikan ke
             * admin — PermissionOverrideService menolak admin memberi
             * izin, jadi memberinya pun tidak membuat admin bisa
             * mengangkat admin lain. Ia tetap di sini sebagai permission
             * super admin supaya gate-nya punya nama.
             */
            'admin' => [
                'users.view',
                'entities.view',
                'audit_logs.view',
                'plans.view',
            ],
        ];

        $entityRoleMap = [
            'owner' => array_keys($entityPermissions),
            /*
             * Role `operator`, bukan `admin` — keputusan user 2026-12-08
             * menghapus tabrakan nama dengan admin platform.
             *
             * Operator entitas mulai dengan LANTAI yang sama sempitnya:
             * melihat QR Code, tidak lebih. Owner lalu memilih —
             * "kelola profil", "kelola konten", atau akses penuh — lewat
             * `entity_member_permissions`.
             *
             * Inilah jawaban frasa "sesuai izin" di PRD §3.2 yang
             * sebelumnya jadi gap di docs/erd.md §14: izinnya per-ANGGOTA,
             * jadi satu role `admin` melayani semua kombinasi.
             *
             * Yang menjaga owner tetap owner tidak ada di tabel ini:
             *   - EntityPolicy::delete / transferOwnership → isRole('owner')
             *   - EntityMemberPolicy → operator tidak boleh menyentuh baris owner
             *   - PermissionOverrideService → owner saja yang memberi izin
             * Jadi memberi operator seluruh permission pun tidak
             * membuatnya owner.
             */
            'operator' => [
                'entity.qrcode.view',
            ],
        ];

        $this->upsertRolePermissions('platform', $platformRoleMap, $platformRoleIds, $permissionIds, array_keys($platformPermissions), $now);
        $this->upsertRolePermissions('entity', $entityRoleMap, $entityRoleIds, $permissionIds, array_keys($entityPermissions), $now);
    }

    /**
     * @param  array<string, string>  $permissions
     */
    private function upsertPermissions(string $scope, array $permissions, \DateTimeInterface $now): void
    {
        $rows = [];

        foreach ($permissions as $slug => $description) {
            $rows[] = [
                'slug' => $slug,
                'scope' => $scope,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('permissions')->upsert(
            $rows,
            ['slug'],
            ['scope', 'description', 'updated_at']
        );
    }

    /**
     * @param  array<string, array<int, string>>  $roleMap
     * @param  Collection<string, int>  $roleIds
     * @param  Collection<string, int>  $permissionIds
     * @param  array<int, string>  $ownedSlugs  slug yang seeder ini deklarasikan — batas prune
     */
    private function upsertRolePermissions(
        string $roleScope,
        array $roleMap,
        $roleIds,
        $permissionIds,
        array $ownedSlugs,
        \DateTimeInterface $now
    ): void {
        $rows = [];

        $owned = [];
        foreach ($ownedSlugs as $slug) {
            if (isset($permissionIds[$slug])) {
                $owned[] = $permissionIds[$slug];
            }
        }

        foreach ($roleMap as $roleSlug => $permissionSlugs) {
            if (! isset($roleIds[$roleSlug])) {
                continue;
            }

            $roleId = $roleIds[$roleSlug];
            $keep = [];

            foreach ($permissionSlugs as $permissionSlug) {
                if (! isset($permissionIds[$permissionSlug])) {
                    continue;
                }

                $keep[] = $permissionIds[$permissionSlug];

                $rows[] = [
                    'role_id' => $roleId,
                    'role_scope' => $roleScope,
                    'permission_id' => $permissionIds[$permissionSlug],
                    'created_at' => $now,
                ];
            }

            /*
             * Prune. `upsert` saja membuat seeder hanya bisa MENAMBAH
             * wewenang: mencabut satu permission dari map tidak akan
             * terlihat sampai `migrate:fresh`, dan di production itu
             * berarti role lama diam-diam menyimpan hak yang sudah
             * dicabut.
             *
             * Dibatasi ke `$owned` — permission yang seeder INI
             * deklarasikan. Tanpa batas itu, seeder fase depan yang
             * memberi `plans.manage` ke super_admin akan dicabut lagi
             * setiap kali seeder ini jalan.
             */
            $prune = array_values(array_diff($owned, $keep));

            if ($prune !== []) {
                DB::table('role_permissions')
                    ->where('role_id', $roleId)
                    ->where('role_scope', $roleScope)
                    ->whereIn('permission_id', $prune)
                    ->delete();
            }
        }

        if ($rows === []) {
            return;
        }

        DB::table('role_permissions')->upsert(
            $rows,
            ['role_id', 'role_scope', 'permission_id'],
            ['created_at']
        );
    }
}
