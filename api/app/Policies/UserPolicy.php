<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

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

    /**
     * "Masuk sebagai" pengguna lain tanpa kata sandinya (keputusan user
     * 2026-12-23). Satu-satunya tempat aturan ini ditulis: dipakai saat
     * token diterbitkan (`ImpersonationController::start`), di SETIAP
     * request yang membawa token itu (`VersionedJwtGuard`), dan sebagai
     * flag `can_impersonate` di daftar pengguna.
     *
     * Pola `managePlatformRole()`: role super admin `&&` izin
     * `users.impersonate`, dan izinnya tidak bisa diberikan per-anggota
     * (`PermissionOverrideService::NON_DELEGABLE_PLATFORM`). Memakai akun
     * orang lain sepenuhnya adalah wewenang terbesar di sistem.
     *
     * Target hanya akun biasa: bukan diri sendiri, bukan staf platform
     * (menyamar sebagai super admin lain atau admin adalah jalan memutar
     * di sekitar dua sumbu role), dan bukan akun yang tidak aktif (akun
     * yang di-suspend tidak bisa masuk sendiri, jadi tidak ada yang perlu
     * dilihat "dari sisi dia").
     */
    public function impersonate(User $user, User $target): Response
    {
        if (! $this->impersonateAny($user)) {
            return Response::deny('Hanya Super Admin yang dapat masuk sebagai pengguna lain.');
        }

        if ($user->id === $target->id) {
            return Response::deny('Tidak dapat masuk sebagai akun sendiri.');
        }

        if ($target->isPlatformStaff()) {
            return Response::deny('Akun staf platform tidak dapat dimasuki. Fitur ini hanya untuk akun pengguna biasa.');
        }

        if ($target->status !== 'active') {
            return Response::deny('Akun ini tidak aktif, jadi tidak dapat dimasuki.');
        }

        return Response::allow();
    }

    /**
     * Separuh aktor dari `impersonate()`: apakah pemanggil boleh menyamar
     * sama sekali. Dibaca daftar pengguna sebagai `abilities.can_impersonate`
     * supaya kolomnya tetap ada di halaman yang kebetulan tidak memuat
     * satu pun akun biasa.
     */
    public function impersonateAny(User $user): bool
    {
        return $user->hasPlatformRole('super_admin')
            && $user->hasPlatformPermission('users.impersonate')
            && $user->status === 'active';
    }
}
