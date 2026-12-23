<?php

namespace App\Services;

use App\Models\EntityMember;
use App\Models\EntityMemberPermission;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserPlatformPermission;
use Illuminate\Validation\UnauthorizedException;
use InvalidArgumentException;

/**
 * SATU-SATUNYA penulis izin per-anggota.
 *
 * Keputusan user 2026-12-08: super admin memberi izin ke admin platform,
 * owner memberi izin ke operator entitas. Semua aturan "siapa boleh
 * memberi apa ke siapa" ada di sini, bukan tersebar di controller — izin
 * yang bisa ditulis dari dua tempat adalah izin yang tidak punya aturan.
 *
 * Empat invarian yang ditegakkan di kelas ini:
 *
 * 1. Hanya super admin (platform) dan owner (entitas) yang memberi izin.
 *    Admin yang bisa memberi izin ke dirinya sendiri adalah eskalasi
 *    wewenang, dan `users.platform_role.manage` tidak mengubah itu.
 * 2. Super admin dan owner tidak bisa dilucuti lewat `deny`. Role mereka
 *    adalah sumber wewenang, bukan sesuatu yang di-override — satu baris
 *    deny ke super admin terakhir mengunci platform tanpa jalan kembali.
 * 3. Scope permission wajib cocok dengan sumbunya. Trigger database sudah
 *    menolaknya; pemeriksaan di sini mengubah error 500 jadi pesan yang
 *    bisa dibaca.
 * 4. Aktor selalu tercatat (`granted_by`). §11.2 mewajibkan perubahan
 *    role tercatat beserta aktornya.
 */
class PermissionOverrideService
{
    /**
     * Permission platform yang override-nya TIDAK berefek apa pun, jadi
     * tidak boleh diberikan. `users.platform_role.manage` dibaca
     * `UserPolicy::managePlatformRole()` bersama `hasPlatformRole('super_admin')`
     * (`&&`): memberikannya ke admin tidak membuat admin lolos. Izin yang
     * bisa diberikan tetapi tidak berefek adalah UI yang berbohong.
     */
    public const NON_DELEGABLE_PLATFORM = ['users.platform_role.manage', 'users.impersonate'];

    /**
     * Alasan `$actor` TIDAK boleh mengatur izin platform `$target`, atau
     * null kalau boleh. Satu-satunya tempat aturan invarian 1 dan 2 sumbu
     * platform ditulis: `setPlatformPermission()` melemparnya, dan
     * `AdminUserResource`/daftar izin membacanya sebagai flag supaya
     * klien tidak menyusun ulang aturan ini sendiri.
     *
     * @return array{0: class-string<\Throwable>, 1: string}|null
     */
    public function platformRefusal(User $actor, User $target): ?array
    {
        if (! $actor->platformRole || $actor->platformRole->slug !== 'super_admin') {
            return [UnauthorizedException::class, 'Hanya Super Admin yang dapat mengatur izin admin platform.'];
        }

        if ($target->platform_role_id === null) {
            return [InvalidArgumentException::class,
                'Pengguna ini bukan staf platform. Beri role platform lebih dulu: '.
                'izin per-anggota menambah wewenang di dalam sumbu, bukan memasukkan orang ke dalamnya.',
            ];
        }

        // Invarian 2: super admin tidak bisa dilucuti.
        if ($target->platformRole?->slug === 'super_admin') {
            return [InvalidArgumentException::class,
                'Super Admin sudah punya akses penuh dan tidak dapat dibatasi lewat izin per-anggota. '.
                'Turunkan role-nya kalau wewenangnya memang harus dikurangi.',
            ];
        }

        return null;
    }

    /**
     * @param  'grant'|'deny'  $effect
     */
    public function setPlatformPermission(
        User $actor,
        User $target,
        string $slug,
        string $effect,
        ?string $reason = null
    ): UserPlatformPermission {
        $this->assertEffect($effect);

        if ($refusal = $this->platformRefusal($actor, $target)) {
            [$exception, $message] = $refusal;
            throw new $exception($message);
        }

        if (in_array($slug, self::NON_DELEGABLE_PLATFORM, true)) {
            throw new InvalidArgumentException(
                'Izin ini melekat pada role Super Admin dan tidak dapat diberikan atau dilarang per-anggota.'
            );
        }

        $permission = $this->resolvePermission($slug, 'platform');

        return UserPlatformPermission::updateOrCreate(
            ['user_id' => $target->id, 'permission_id' => $permission->id],
            ['effect' => $effect, 'granted_by' => $actor->id, 'reason' => $reason]
        );
    }

    /**
     * @param  'grant'|'deny'  $effect
     */
    public function setEntityPermission(
        User $actor,
        EntityMember $target,
        string $slug,
        string $effect,
        ?string $reason = null
    ): EntityMemberPermission {
        $this->assertEffect($effect);

        $actorMembership = $actor->entityMembershipFor($target->entity);

        /*
         * Invarian 1 pada sumbu entitas: owner saja, dan owner DI ENTITAS
         * ITU. Owner entitas lain tidak relevan di sini — kalau tidak,
         * siapa pun yang punya satu entitas bisa mengatur izin di entitas
         * orang lain.
         */
        if (! $actorMembership?->isRole('owner')) {
            throw new UnauthorizedException('Hanya Owner entitas yang dapat mengatur izin pengelola.');
        }

        // Invarian 2: owner tidak bisa dilucuti, termasuk oleh owner lain.
        if ($target->isRole('owner')) {
            throw new InvalidArgumentException(
                'Owner sudah punya akses penuh dan tidak dapat dibatasi lewat izin per-anggota.'
            );
        }

        $permission = $this->resolvePermission($slug, 'entity');

        return EntityMemberPermission::updateOrCreate(
            ['entity_member_id' => $target->id, 'permission_id' => $permission->id],
            ['effect' => $effect, 'granted_by' => $actor->id, 'reason' => $reason]
        );
    }

    /**
     * Mencabut override — mengembalikan wewenang ke apa pun yang role
     * berikan. Beda dari `deny`: deny menolak walau role mengizinkan.
     */
    public function clearPlatformPermission(User $actor, User $target, string $slug): void
    {
        if (! $actor->platformRole || $actor->platformRole->slug !== 'super_admin') {
            throw new UnauthorizedException('Hanya Super Admin yang dapat mengatur izin admin platform.');
        }

        UserPlatformPermission::where('user_id', $target->id)
            ->whereHas('permission', fn ($q) => $q->where('slug', $slug))
            ->delete();
    }

    public function clearEntityPermission(User $actor, EntityMember $target, string $slug): void
    {
        if (! $actor->entityMembershipFor($target->entity)?->isRole('owner')) {
            throw new UnauthorizedException('Hanya Owner entitas yang dapat mengatur izin pengelola.');
        }

        EntityMemberPermission::where('entity_member_id', $target->id)
            ->whereHas('permission', fn ($q) => $q->where('slug', $slug))
            ->delete();
    }

    private function assertEffect(string $effect): void
    {
        if (! in_array($effect, ['grant', 'deny'], true)) {
            throw new InvalidArgumentException("Effect harus 'grant' atau 'deny', diberi '{$effect}'.");
        }
    }

    /**
     * Invarian 3. Permission dicari dengan scope-nya sekaligus, jadi slug
     * entitas yang dikirim ke sumbu platform tidak ketemu dan gagal di
     * sini — bukan di trigger database.
     */
    private function resolvePermission(string $slug, string $scope): Permission
    {
        $permission = Permission::where('slug', $slug)->where('scope', $scope)->first();

        if (! $permission) {
            throw new InvalidArgumentException(
                "Permission '{$slug}' tidak ada di scope '{$scope}'."
            );
        }

        return $permission;
    }
}
