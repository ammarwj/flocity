<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

/**
 * Gate paket/fitur admin platform (docs/phase2-progress.md Tahap 3).
 * Sumbu PLATFORM murni, sama seperti `PublicServicePolicy` — `Plan`
 * tidak punya pemilik entitas, jadi tidak ada sumbu entitas di sini
 * sama sekali. Gate memeriksa PERMISSION (`plans.view`/`plans.manage`),
 * TIDAK PERNAH `$role->slug === 'admin'` (CLAUDE.md "wewenang datang
 * dari izin per-anggota, bukan dari nama role").
 */
class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPlatformPermission('plans.view');
    }

    public function view(User $user, Plan $plan): bool
    {
        return $user->hasPlatformPermission('plans.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPlatformPermission('plans.manage');
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->hasPlatformPermission('plans.manage');
    }

    /**
     * Sync fitur satu paket (`PUT /{plan}/features`) — wewenang sama
     * dengan update: mengubah batas adalah mengubah konfigurasi paket.
     */
    public function syncFeatures(User $user, Plan $plan): bool
    {
        return $user->hasPlatformPermission('plans.manage');
    }
}
