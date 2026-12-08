<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\User;

/**
 * Dua sumbu TIDAK PERNAH dicampur: `before()` menjawab sumbu platform
 * (users.platform_role_id), method-method lain menjawab sumbu entitas
 * (entity_members.entity_role_id) via EntityMember::hasPermission().
 * Satu-satunya tempat kedua sumbu bertemu sengaja ditulis eksplisit di
 * sini, bukan di controller.
 */
class EntityPolicy
{
    /**
     * Override admin platform. Hanya menjawab "ya" untuk moderasi
     * platform (lihat pasal §3.1 vs §3.2) — admin platform TIDAK
     * otomatis diberi hak owner (update profil, hapus entitas) kecuali
     * dia juga member di entitas itu; itu diputuskan dengan TIDAK
     * meng-override untuk method-method tersebut (return null supaya
     * lanjut ke pengecekan keanggotaan di bawah).
     */
    public function before(User $user, string $ability): ?bool
    {
        if (in_array($ability, ['viewAny', 'viewAnyAsAdmin', 'suspend', 'unsuspend', 'manageStatus'], true)) {
            if ($user->hasPlatformPermission('entities.manage')) {
                return true;
            }
            if (in_array($ability, ['viewAny', 'viewAnyAsAdmin'], true) && $user->hasPlatformPermission('entities.view')) {
                return true;
            }
        }

        return null;
    }

    /**
     * Direktori publik: siapapun (termasuk anon) boleh lihat entitas
     * published. Ini TIDAK lewat Policy — dipanggil langsung di
     * controller via Entity::published(). Method ini hanya untuk
     * viewer yang login melihat entitas yang BUKAN published (draft,
     * dsb), yang hanya boleh anggotanya.
     */
    public function view(User $user, Entity $entity): bool
    {
        if ($entity->status === 'published') {
            return true;
        }

        return $user->entityMembershipFor($entity) !== null;
    }

    public function create(User $user): bool
    {
        return true; // registrasi entitas baru: siapapun yang login boleh membuat entitas.
    }

    public function update(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.profile.manage');
    }

    public function publish(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.publish');
    }

    /**
     * Hapus entitas: owner saja (bukan admin entitas), lihat ERD §3 —
     * aksi paling destruktif, tidak didelegasikan ke permission admin.
     */
    public function delete(User $user, Entity $entity): bool
    {
        return $user->entityMembershipFor($entity)?->isRole('owner') ?? false;
    }

    public function manageMembers(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.members.manage');
    }

    /**
     * Transfer ownership: owner saja, sama alasan dengan delete().
     */
    public function transferOwnership(User $user, Entity $entity): bool
    {
        return $user->entityMembershipFor($entity)?->isRole('owner') ?? false;
    }

    /**
     * Moderasi platform: suspend/unsuspend entitas. Dijawab `before()`
     * di atas untuk admin platform; member biasa (termasuk owner)
     * TIDAK pernah boleh — makanya default di sini false.
     */
    public function suspend(User $user, Entity $entity): bool
    {
        return false;
    }

    public function unsuspend(User $user, Entity $entity): bool
    {
        return false;
    }

    public function viewAnyAsAdmin(User $user): bool
    {
        return false;
    }

    /**
     * Admin platform mengubah status entitas (`draft`/`published`/
     * `unpublished`/`suspended`) lewat endpoint #6 admin. Dijawab
     * `before()` lewat `entities.manage`; member entitas (termasuk
     * owner) TIDAK pernah boleh lewat jalur ini — publikasi normal
     * tetap lewat `publish()`/`unpublish()` di dashboard entitas.
     */
    public function manageStatus(User $user, Entity $entity): bool
    {
        return false;
    }
}
