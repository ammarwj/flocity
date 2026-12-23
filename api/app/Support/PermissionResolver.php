<?php

namespace App\Support;

use App\Models\EntityMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PENJAWAB TUNGGAL untuk "apakah X boleh melakukan Y".
 *
 * Sejak keputusan 2026-12-08, wewenang datang dari DUA lapis: role
 * (`role_permissions`) dan izin per-anggota (`user_platform_permissions`,
 * `entity_member_permissions`). Presedensnya ditetapkan di sini dan tidak
 * di tempat lain — dua pembaca satu aturan adalah bug yang menunggu.
 *
 *   1. deny  per-anggota  → false, mengalahkan segalanya
 *   2. grant per-anggota  → true
 *   3. role                → apa pun yang dipunya role-nya
 *
 * `deny` menang atas `grant` dan atas role supaya mencabut SATU wewenang
 * dari seorang admin tidak perlu role baru. Tanpa itu, satu-satunya cara
 * adalah membuat role per kombinasi wewenang — persis ledakan role yang
 * keputusan ini hapus.
 *
 * Super admin platform dan owner entitas TIDAK lewat jalur ini sebagai
 * kasus khusus. Keduanya dapat seluruh permission dari role-nya di
 * seeder, jadi lapis 3 sudah menjawabnya. Yang menjaga keduanya dari
 * dilucuti adalah guard di lapis penulisan (lihat
 * PermissionOverrideService), bukan pengecualian di pembacaan — gate yang
 * punya pengecualian tersembunyi adalah gate yang tidak bisa diuji.
 */
class PermissionResolver
{
    /**
     * Sumbu PLATFORM. Dipanggil lewat User::hasPlatformPermission().
     */
    public static function platform(User $user, string $slug): bool
    {
        if ($user->platform_role_id === null) {
            // Bukan staf platform. Tidak ada izin per-anggota yang bisa
            // mengubah itu — override menambah wewenang di dalam sumbu,
            // bukan memasukkan orang ke dalamnya.
            return false;
        }

        $override = static::overrideEffect(
            'user_platform_permissions',
            'user_id',
            $user->id,
            $slug,
            'platform'
        );

        if ($override !== null) {
            return $override === 'grant';
        }

        return $user->platformRole?->hasPermission($slug) ?? false;
    }

    /**
     * Rincian SELURUH permission platform untuk satu user, dipakai dialog
     * izin di /admin/pengguna. Tiap baris menjawab tiga hal yang berbeda:
     *
     *   - from_role : apakah role-nya sendiri memberi permission ini
     *   - override  : 'grant' | 'deny' | null (izin per-anggota)
     *   - effective : jawaban akhir, DIAMBIL DARI platform() di atas
     *
     * `effective` sengaja tidak dihitung ulang dari dua kolom pertama di
     * sini: presedens deny > grant > role hanya ditulis di platform(),
     * dan fungsi ini memanggilnya, bukan menirunya.
     *
     * @return list<array{slug: string, description: string, from_role: bool, override: ?string, effective: bool}>
     */
    public static function platformBreakdown(User $user): array
    {
        $roleSlugs = $user->platformRole
            ? $user->platformRole->permissions()->pluck('slug')->all()
            : [];

        $overrides = DB::table('user_platform_permissions')
            ->join('permissions', 'permissions.id', '=', 'user_platform_permissions.permission_id')
            ->where('user_platform_permissions.user_id', $user->id)
            ->where('permissions.scope', 'platform')
            ->pluck('user_platform_permissions.effect', 'permissions.slug');

        return DB::table('permissions')
            ->where('scope', 'platform')
            ->orderBy('id')
            ->get(['slug', 'description'])
            ->map(fn ($row) => [
                'slug' => $row->slug,
                'description' => (string) $row->description,
                'from_role' => in_array($row->slug, $roleSlugs, true),
                'override' => $overrides[$row->slug] ?? null,
                'effective' => static::platform($user, $row->slug),
            ])
            ->values()
            ->all();
    }

    /**
     * Sumbu ENTITAS. Dipanggil lewat EntityMember::hasPermission().
     *
     * Keanggotaan yang belum diterima (`accepted_at` null) tidak punya
     * wewenang apa pun — undangan bukan keanggotaan.
     */
    public static function entityMember(EntityMember $member, string $slug): bool
    {
        if ($member->accepted_at === null) {
            return false;
        }

        $override = static::overrideEffect(
            'entity_member_permissions',
            'entity_member_id',
            $member->id,
            $slug,
            'entity'
        );

        if ($override !== null) {
            return $override === 'grant';
        }

        return $member->entityRole?->hasPermission($slug) ?? false;
    }

    /**
     * 'grant' | 'deny' | null (tidak ada override untuk slug ini).
     *
     * Join ke `permissions` sekaligus menyaring `scope`: trigger database
     * sudah mencegah scope salah masuk, pemeriksaan di sini menjaga agar
     * baris yang lolos lewat jalur lain (restore dump, migrasi manual)
     * tetap tidak dibaca di sumbu yang bukan miliknya.
     */
    private static function overrideEffect(
        string $table,
        string $ownerColumn,
        int $ownerId,
        string $slug,
        string $scope
    ): ?string {
        return DB::table($table)
            ->join('permissions', 'permissions.id', '=', $table.'.permission_id')
            ->where($table.'.'.$ownerColumn, $ownerId)
            ->where('permissions.slug', $slug)
            ->where('permissions.scope', $scope)
            ->value($table.'.effect');
    }
}
