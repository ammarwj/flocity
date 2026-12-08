<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang PERTAMA seluruh grup `/api/admin`, sebelum permission spesifik
 * diperiksa (CLAUDE.md tugas ini — "cek isPlatformStaff() di awal supaya
 * user biasa langsung 403 bukan lolos ke permission check yang
 * kebetulan false karena alasan lain").
 *
 * Dipasang SESUDAH `auth:api` di route group: kalau token tidak ada/
 * rusak, `auth:api` sudah menjawab 401 sebelum middleware ini jalan.
 * Pengelola entitas (platform_role_id NULL) berhenti di sini dengan 403,
 * bukan diam-diam lolos ke Policy yang menjawab false karena permission
 * platform yang ditanyakan memang tidak relevan untuknya.
 */
class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isPlatformStaff()) {
            abort(403, 'Hanya staf platform yang dapat mengakses area ini.');
        }

        return $next($request);
    }
}
