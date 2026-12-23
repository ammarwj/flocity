<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `not.impersonating`. Menutup aksi yang hanya boleh dilakukan pemilik
 * akun sendiri, walau super admin sedang memakai akunnya. Saat ini: ganti
 * kata sandi. Mengganti sandi orang lain lewat penyamaran berarti
 * mengambil alih akunnya, dan itu juga mengeluarkan pemiliknya dari
 * semua perangkat.
 */
class RejectImpersonation
{
    public const MESSAGE = 'Tidak tersedia saat masuk sebagai pengguna lain.';

    public function handle(Request $request, Closure $next): Response
    {
        if (Impersonation::active()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return $next($request);
    }
}
