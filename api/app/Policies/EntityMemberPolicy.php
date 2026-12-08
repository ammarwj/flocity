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
 */
class EntityMemberPolicy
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
