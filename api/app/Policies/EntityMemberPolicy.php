<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\User;

/**
 * Kelola anggota entitas (undang, ubah role, keluarkan).
 *
 * Sejak keputusan user 2026-12-08, siapa yang boleh TIDAK lagi ditentukan
 * nama role: role entitas hanya `owner` dan `operator`, dan operator
 * boleh kelola anggota hanya kalau owner memberinya
 * `entity.members.manage` lewat `entity_member_permissions`. Policy ini
 * memeriksa permission, bukan slug role — kecuali untuk melindungi baris
 * owner, yang memang soal kepemilikan dan bukan soal wewenang.
 *
 * NOL `before()` yang meloloskan staf platform (keputusan user
 * 2026-12-17, keempat dan terakhir dari pola yang sama — ketiga lain:
 * `EntityMediaPolicy`, `EntityCatalogItemPolicy`, `EntityArticlePolicy`).
 * Sebelumnya `hasPlatformPermission('entities.manage')` → `true` untuk
 * SEMUA ability: staf platform tanpa keanggotaan bisa mengundang
 * pengelola, melihat daftar anggota, dan mengeluarkan anggota (termasuk
 * owner) di entitas MANA PUN. Rantai yang paling berbahaya: satu akun
 * platform mengundang DIRINYA SENDIRI, lalu — sesudah menerima — punya
 * akses yang sah ke kiriman formulir warga (`entity.forms.submissions.view`),
 * data pribadi yang bukan miliknya. "Dua sumbu role terpisah" (CLAUDE.md)
 * tidak mengenal pengecualian untuk sumbu yang lebih tinggi. Moderasi
 * platform tetap lewat `EntityPolicy::manageStatus()`/`suspend()`
 * (menyembunyikan profil), bukan lewat menjadi pengelolanya.
 */
class EntityMemberPolicy
{
    public function viewAny(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.members.manage');
    }

    public function invite(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.members.manage');
    }

    /**
     * Admin entitas boleh mengelola member, tapi TIDAK boleh mengubah
     * atau mengeluarkan owner — hanya owner sendiri yang boleh
     * menyentuh baris owner (termasuk melepas dirinya).
     */
    public function update(User $user, EntityMember $member): bool
    {
        $actingMembership = $user->entityMembershipFor($member->entity);

        if ($actingMembership === null) {
            return false;
        }

        if ($member->isRole('owner') && ! $actingMembership->isRole('owner')) {
            return false;
        }

        return $actingMembership->hasPermission('entity.members.manage');
    }

    public function remove(User $user, EntityMember $member): bool
    {
        return $this->update($user, $member);
    }
}
