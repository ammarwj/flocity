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
    public function viewAny(User $user): bool
    {
        return true; // dibaca publik tanpa login; method ini untuk dashboard admin.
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
}
