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
    /**
     * Membuat akun baru dari dashboard admin. Izinnya `users.create`,
     * bukan nama role. Akun yang dibuat lewat jalur ini akun BIASA kecuali
     * aktor juga lolos `managePlatformRole` (diperiksa terpisah di
     * controller), jadi admin yang diberi izin ini tidak bisa mengangkat
     * admin lain lewat pintu samping.
     */
    public function create(User $user): bool
    {
        return $user->hasPlatformPermission('users.create');
    }

    public function manage(User $user, User $target): bool
    {
        return $user->hasPlatformPermission('users.manage');
    }

    /**
     * Memberi/mencabut role platform user lain — privilese Super Admin
     * MURNI (keputusan user, CLAUDE.md tugas admin: "JANGAN hanya
     * andalkan permission check"). `users.platform_role.manage` tetap
     * diperiksa supaya gate punya nama yang konsisten dengan permission
     * lain, tapi `hasPlatformRole('super_admin')` adalah syarat yang
     * sesungguhnya membatasi — override lewat `user_platform_permissions`
     * tidak bisa membuat admin biasa lolos dari sini, karena kondisinya
     * `&&`, bukan permission sendirian.
     */
    public function managePlatformRole(User $user, ?User $target = null): bool
    {
        return $user->hasPlatformRole('super_admin')
            && $user->hasPlatformPermission('users.platform_role.manage');
    }
}
