<?php

namespace App\Policies;

use App\Models\Entity;
use App\Models\User;

/**
 * Statistik entitas — HANYA pengelola berizin `entity.analytics.view`
 * di entitas itu (deny > grant > role lewat `PermissionResolver`).
 * NOL `before()`: staf platform, termasuk super admin, bukan pengelola
 * entitas (empat policy lain sudah ditutup dengan pola yang sama).
 */
class DailyAnalyticPolicy
{
    public function viewAny(User $user, Entity $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.analytics.view');
    }
}
