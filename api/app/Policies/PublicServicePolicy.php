<?php

namespace App\Policies;

use App\Models\PublicService;
use App\Models\User;

/**
 * `public_services` tidak punya entity_id dan tidak punya pemilik (PRD
 * §5.6) — tidak ada sumbu entitas di sini sama sekali, murni gate
 * platform. Role ENTITAS (entity_role) tidak relevan dan tidak pernah
 * lolos: user tanpa `platform_role_id` selalu ditolak di sini walau dia
 * owner/operator di seratus entitas.
 */
class PublicServicePolicy
{
    /**
     * Audit keamanan 2026-12-10: method ini sebelumnya `return true`
     * tanpa gerbang apa pun — komentar lama ("dibaca publik tanpa
     * login") keliru, `viewAny()` di Policy ini HANYA dipanggil oleh
     * `GET /api/admin/public-services` (lihat
     * `PublicServiceController::index()` admin), yang SUDAH di
     * belakang `platform.staff`. Tapi `platform.staff` hanya
     * menyaring "staf platform MANA PUN" — staf ber-role `admin` TANPA
     * satu permission pun untuk layanan publik tetap lolos ke daftar
     * DRAFT (termasuk layanan yang belum diverifikasi/dipublikasikan)
     * selama `viewAny()` selalu `true`. Disamakan dengan `view()`:
     * `manage` ATAU `publish`.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPlatformPermission('public_services.manage')
            || $user->hasPlatformPermission('public_services.publish');
    }

    /**
     * Melihat SATU layanan di dashboard admin (termasuk draft) —
     * `manage` ATAU `publish`, audit `qa` 2026-12-10: admin
     * `publish`-only (verification officer) harus bisa MEMBUKA halaman
     * detail untuk menerbitkan, walau dia tidak boleh mengubah datanya.
     * `update()`/`destroy()` di bawah TETAP hanya `manage` — jangan
     * longgarkan itu, admin `publish`-only tidak boleh menulis data
     * layanan, hanya menerbitkan/mencabutnya.
     */
    public function view(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.manage')
            || $user->hasPlatformPermission('public_services.publish');
    }

    public function create(User $user): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }

    public function update(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }

    public function delete(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }

    /**
     * PRD §5.6 — layanan darurat wajib terverifikasi SEBELUM dipublikasikan.
     * Maka menerbitkan BUKAN bagian dari `public_services.manage`: content
     * operator boleh menyusun datanya, hanya verification officer (dan
     * super admin) boleh menerbitkannya.
     */
    public function publish(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.publish');
    }

    /**
     * Mencabut dari publik adalah kebalikan tindakan `publish`, bukan
     * bagian dari menyusun data — permission-nya sama dengan
     * `publish`, bukan `manage`.
     */
    public function unpublish(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.publish');
    }

    /**
     * Menandai layanan sudah diperiksa (`last_verified_at`+`verified_by`)
     * adalah bagian dari menyusun/memelihara data layanan, BUKAN
     * menerbitkannya — tetap bisa ditolak publish walau sudah
     * diverifikasi (ERD §7, docs/phase3-progress.md §0.1). Permission
     * `public_services.manage`, konsisten dengan `create`/`update`.
     */
    public function verify(User $user, PublicService $service): bool
    {
        return $user->hasPlatformPermission('public_services.manage');
    }
}
