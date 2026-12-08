<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\EntityVerification;
use App\Models\User;

/**
 * Verifikasi entitas. Pengajuan dokumen milik pengelola entitas
 * (owner/admin — entity.profile.manage cukup luas untuk ini); KEPUTUSAN
 * verifikasi (approve/reject/suspend) murni admin platform via
 * `verifications.manage` — tidak ada jalur member entitas yang bisa
 * mengubah status verifikasinya sendiri (PRD §8.4: Verified hanya dari
 * keputusan verification officer).
 */
class EntityVerificationPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (in_array($ability, ['review', 'approve', 'reject', 'suspend'], true)) {
            return $user->hasPlatformPermission('verifications.manage') ? true : false;
        }

        return null;
    }

    public function view(User $user, EntityVerification $verification): bool
    {
        return $user->entityMembershipFor($verification->entity) !== null;
    }

    public function submit(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.profile.manage');
    }

    // review/approve/reject/suspend dijawab before() — member entitas
    // tidak pernah lolos ke sini, jadi default aman adalah false.
    public function review(User $user, EntityVerification $verification): bool
    {
        return false;
    }

    public function approve(User $user, EntityVerification $verification): bool
    {
        return false;
    }

    public function reject(User $user, EntityVerification $verification): bool
    {
        return false;
    }

    public function suspend(User $user, EntityVerification $verification): bool
    {
        return false;
    }
}
