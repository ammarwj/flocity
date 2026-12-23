<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun hasil undangan yang masih memakai kata sandi awal
 * (`users.must_change_password`) hanya boleh membuat kata sandi baru.
 *
 * Kata sandi awal sama untuk setiap akun undangan (keputusan user
 * 2026-12-23, `config('invitations.default_password')`). Siapa pun yang
 * tahu nilainya dan email operator baru bisa masuk; middleware ini
 * memastikan sesi seperti itu tidak bisa membaca atau mengubah data
 * entitas apa pun, hanya mengganti kata sandi. Ia tidak menutup risiko
 * orang lain mendahului pemilik akun membuat kata sandi; itu harga dari
 * kata sandi bersama, dan dicatat di docs.
 *
 * Dipasang di grup middleware `api` (bukan per rute) supaya rute baru
 * ber-`auth:api` otomatis ikut terkunci. Rute publik (tanpa `auth:api`)
 * tidak pernah tersentuh, walau request-nya membawa token: ia memang
 * terbuka untuk siapa pun (PRD §19 poin 3-4). Sesi "masuk sebagai" milik
 * super admin dikecualikan: yang dikunci adalah orang yang masuk dengan
 * kata sandi awal, bukan staf yang sedang membantu.
 */
class EnsurePasswordChanged
{
    public const MESSAGE = 'Buat kata sandi baru dulu sebelum melanjutkan.';

    public const CODE = 'password_change_required';

    /** Rute yang tetap terbuka untuk akun yang terkunci. */
    private const ALLOWED = [
        'api/auth/me',
        'api/auth/logout',
        'api/auth/refresh',
        'api/account/initial-password',
        'api/account/password',
        'api/invitation-links/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null || $request->is(...self::ALLOWED) || ! $this->requiresLogin($request)) {
            return $next($request);
        }

        $user = Auth::guard('api')->user();

        if ($user !== null && $user->must_change_password && ! Impersonation::active()) {
            return response()->json(['message' => self::MESSAGE, 'code' => self::CODE], 403);
        }

        return $next($request);
    }

    private function requiresLogin(Request $request): bool
    {
        $route = $request->route();

        return $route !== null && in_array('auth:api', $route->gatherMiddleware(), true);
    }
}
