<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\User;

/**
 * Galeri/logo/cover entitas. Gate-nya `entity.gallery.manage`.
 *
 * Owner selalu punya (dari role). Operator punya hanya kalau owner
 * memberinya lewat `entity_member_permissions` — keputusan user
 * 2026-12-08 memindahkan pembedaan "kelola konten" vs "kelola profil"
 * dari nama role ke izin per-anggota, jadi policy ini tidak pernah
 * memeriksa slug role.
 */
class EntityMediaPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasPlatformPermission('entities.manage')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user, Entity $entity): bool
    {
        // Galeri publik dibaca tanpa Policy (direktori/profil); ini
        // untuk dashboard pengelola melihat galeri mentah (termasuk
        // yang disembunyikan batas paket).
        return $user->entityMembershipFor($entity) !== null;
    }

    public function create(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.gallery.manage');
    }

    public function update(User $user, EntityMedia $media): bool
    {
        return $user->hasEntityPermission($media->entity, 'entity.gallery.manage');
    }

    public function delete(User $user, EntityMedia $media): bool
    {
        return $user->hasEntityPermission($media->entity, 'entity.gallery.manage');
    }

    public function reorder(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.gallery.manage');
    }
}
