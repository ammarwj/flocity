<?php

namespace App\Policies;

use App\Models\User;

/**
 * Kelola pengguna (akun) di dashboard admin platform — sumbu platform
 * murni, sama seperti PublicServicePolicy. Admin entitas tidak relevan.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPlatformPermission('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->id === $target->id || $user->hasPlatformPermission('users.view');
    }

    /**
     * Ubah status akun (suspend/ban) atau role platform user lain:
     * admin-platform-only. Ini method acuan untuk pasangan test (c) —
     * admin ENTITAS harus ditolak di sini, admin PLATFORM harus lolos.
     */
    public function manage(User $user, User $target): bool
    {
        return $user->hasPlatformPermission('users.manage');
    }
}
