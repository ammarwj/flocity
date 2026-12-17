<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\User;

/**
 * Galeri/logo/cover entitas. Gate wewenang SATU-SATUNYA:
 * `entity.gallery.manage`, dipanggil lewat `$this->authorize()` —
 * tidak ada `if` role di sini (CLAUDE.md "Authorization lewat
 * Policy"). Pola persis `EntityCatalogItemPolicy`/`EntityArticlePolicy`.
 *
 * Owner selalu punya (dari role). Operator punya hanya kalau owner
 * memberinya lewat `entity_member_permissions` — keputusan user
 * 2026-12-08 memindahkan pembedaan "kelola konten" vs "kelola profil"
 * dari nama role ke izin per-anggota, jadi policy ini tidak pernah
 * memeriksa slug role.
 *
 * NOL `before()` yang meloloskan staf platform (keputusan user
 * 2026-12-11, menyelaraskan dengan `EntityCatalogItemPolicy`/
 * `EntityArticlePolicy`). Policy ini sebelumnya punya
 * `hasPlatformPermission('entities.manage')` → `true` untuk SEMUA
 * ability — super admin platform TANPA keanggotaan apa pun bisa
 * mengunggah, mengubah, menghapus, dan mengurutkan ulang galeri milik
 * entitas siapa pun. Sama seperti katalog/artikel: moderasi platform
 * tetap bisa MENYEMBUNYIKAN seluruh profil lewat endpoint status
 * entitas Phase 1 (`EntityPolicy::manageStatus()`); yang hilang di
 * sini hanya kemampuan mengarang/mengubah konten galerinya.
 */
class EntityMediaPolicy
{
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
