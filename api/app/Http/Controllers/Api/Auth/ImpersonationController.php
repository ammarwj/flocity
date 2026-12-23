<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthUserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * "Masuk sebagai" (keputusan user 2026-12-23): super admin membuka akun
 * pengguna biasa tanpa kata sandinya.
 *
 * Bentuknya token JWT milik TARGET yang membawa claim `imp` = ulid super
 * admin. API tidak menyimpan "sesi penyamaran" di mana pun: token itulah
 * buktinya, divalidasi ulang di setiap request oleh `VersionedJwtGuard`.
 *
 * Token super admin sendiri TIDAK disentuh di sini. Kembali ke akun admin
 * adalah urusan web (token lama disimpan di cookie httpOnly terpisah),
 * sehingga refresh halaman tidak pernah mengembalikan admin; hanya tombol
 * "Kembali" yang memanggil `stop()` lalu menukar cookie.
 */
class ImpersonationController extends Controller
{
    /**
     * POST /api/admin/users/{ulid}/impersonate. Gate dan alasan penolakan
     * seluruhnya di `UserPolicy::impersonate()`.
     */
    public function start(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // `inspect`, bukan `authorize`: handler 403 global meratakan semua
        // pesan Policy jadi kalimat generik (supaya data orang lain tidak
        // bocor lewat pesan). Alasan di sini tentang akun target yang sudah
        // terlihat di daftar pengguna, jadi aman dan berguna diteruskan.
        $decision = Gate::forUser($actor)->inspect('impersonate', $user);

        if ($decision->denied()) {
            return response()->json(['message' => $decision->message()], 403);
        }

        // Claim kustom menempel di DUA singleton library: `claims()` di JWT
        // dan koleksi claim di payload Factory (yang menumpuk antar token,
        // bukan menimpa). Tanpa mengosongkan keduanya, token BERIKUTNYA
        // yang diterbitkan proses ini (login siapa pun, refresh, di worker
        // yang hidup lama) ikut membawa `imp`. Dibuktikan
        // ImpersonationTest::test_impersonation_claim_does_not_stick_...
        // Dikosongkan juga SEBELUM: men-decode token super admin di awal
        // request ini sudah menaruh claim-nya di Factory yang sama.
        JWTAuth::factory()->emptyClaims();

        try {
            $token = JWTAuth::claims([Impersonation::CLAIM => $actor->ulid])->fromUser($user);
        } finally {
            JWTAuth::claims([]);
            JWTAuth::factory()->emptyClaims();
        }

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'auth.impersonation.started',
            subjectType: 'users',
            subjectId: $user->id,
            ipHash: $this->ipHash($request),
        );

        return response()->json([
            'user' => new AuthUserResource($user),
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
        ]);
    }

    /**
     * POST /api/auth/impersonation/stop. Dipanggil web saat tombol
     * "Kembali" ditekan: token penyamaran dicabut (blacklist) supaya tidak
     * bisa dipakai lagi, lalu dicatat. Token biasa ditolak 422: endpoint
     * ini bukan logout kedua.
     */
    public function stop(Request $request): JsonResponse
    {
        $impersonator = Impersonation::currentImpersonator();

        if ($impersonator === null) {
            return response()->json([
                'message' => 'Sesi ini bukan sesi masuk sebagai pengguna lain.',
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();

        AuditLog::record(
            actorId: $impersonator->id,
            actorType: 'user',
            action: 'auth.impersonation.stopped',
            subjectType: 'users',
            subjectId: $user->id,
            ipHash: $this->ipHash($request),
        );

        try {
            JWTAuth::invalidate(JWTAuth::parseToken()->getToken());
        } catch (JWTException) {
            // Token sudah tidak valid: tidak ada yang perlu dicabut lagi.
        }

        return response()->json(['message' => 'Kembali ke akun Anda.']);
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
