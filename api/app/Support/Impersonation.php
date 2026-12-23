<?php

namespace App\Support;

use App\Auth\VersionedJwtGuard;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Pembaca tunggal "apakah request ini sesi masuk-sebagai, dan siapa
 * penyamarnya" (fitur keputusan user 2026-12-23).
 *
 * Sumbernya selalu guard `api` (`VersionedJwtGuard::impersonator()`), yang
 * sudah memvalidasi claim `imp` terhadap `UserPolicy::impersonate()`. Tidak
 * ada pembaca lain yang mengurai claim itu sendiri: pembaca kedua yang
 * lupa memvalidasi akan percaya token milik super admin yang sudah
 * diturunkan.
 */
final class Impersonation
{
    /** Claim JWT pembawa ulid super admin yang menyamar. */
    public const CLAIM = 'imp';

    public static function currentImpersonator(): ?User
    {
        try {
            $guard = Auth::guard('api');
        } catch (Throwable) {
            return null;
        }

        return $guard instanceof VersionedJwtGuard ? $guard->impersonator() : null;
    }

    public static function currentImpersonatorId(): ?int
    {
        return self::currentImpersonator()?->id;
    }

    public static function active(): bool
    {
        return self::currentImpersonator() !== null;
    }
}
