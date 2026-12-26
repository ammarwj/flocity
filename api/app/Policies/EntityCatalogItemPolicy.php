<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityCatalogItem;
use App\Models\User;

/**
 * Katalog produk & layanan entitas. Gate wewenang SATU-SATUNYA:
 * `entity.catalog.manage` (docs/phase4-progress.md §0.3), dipanggil
 * lewat `$this->authorize()` di controller — tidak ada `if` role di
 * sini (CLAUDE.md "Authorization lewat Policy"). Pola persis
 * `EntityMediaPolicy`.
 *
 * Owner selalu punya (lantai role). Operator punya hanya kalau owner
 * memberinya lewat `entity_member_permissions` — wewenang dari izin
 * per-anggota, bukan dari nama role (keputusan user 2026-12-08).
 *
 * NOL `before()` yang meloloskan staf platform (audit keamanan
 * 2026-12-11). Policy ini sebelumnya menyalin `before()` dari
 * `EntityMediaPolicy`: `hasPlatformPermission('entities.manage')` →
 * `true` untuk SEMUA ability. Terbukti lewat HTTP: super admin platform
 * **tanpa keanggotaan apa pun** membalas 201 saat menyisipkan item
 * katalog ke profil publik orang lain, dan 200 saat membaca katalog
 * mentahnya — padahal CLAUDE.md "dua sumbu role terpisah" dan
 * acceptance Phase 1 menyatakan sebaliknya ("Akun lain membuka
 * /dashboard/entitas/{ulid} milik orang lain: nol kebocoran …
 * **termasuk super admin**"). `entities.manage` sendiri diberi nama
 * sempit di `PermissionSeeder` — "mengubah status publikasi,
 * menonaktifkan profil entitas" — dan menulis isi katalog milik
 * pemilik entitas bukan itu. Moderasi platform tetap bisa
 * MENYEMBUNYIKAN seluruh profil lewat endpoint status entitas Phase 1;
 * yang hilang di sini hanya kemampuan mengarang kontennya.
 */
class EntityCatalogItemPolicy
{
    public function viewAny(User $user, Entity $entity): bool
    {
        // Katalog publik dibaca tanpa Policy (direktori/profil); ini
        // untuk dashboard pengelola melihat katalog mentah (termasuk
        // yang disembunyikan batas paket).
        return $user->entityMembershipFor($entity) !== null;
    }

    public function create(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.catalog.manage');
    }

    public function update(User $user, EntityCatalogItem $item): bool
    {
        return $user->hasEntityPermission($item->entity, 'entity.catalog.manage');
    }

    public function delete(User $user, EntityCatalogItem $item): bool
    {
        return $user->hasEntityPermission($item->entity, 'entity.catalog.manage');
    }

    public function reorder(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.catalog.manage');
    }

    public function updateLayout(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.catalog.manage');
    }
}
