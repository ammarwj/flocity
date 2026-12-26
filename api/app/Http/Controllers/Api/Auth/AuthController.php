<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Auth JWT bearer, guard `api` (CLAUDE.md "Stack" — bukan cookie
 * session). Setiap method di sini adalah satu-satunya penulis untuk
 * aksinya; tidak ada logika auth lain tersebar di controller lain.
 */
class AuthController extends Controller
{
    /**
     * POST /register. Hanya membuat akun — entitas dibuat lewat endpoint
     * terpisah (EntityPolicy::create). Password_reset_tokens dan
     * email_verified_at TIDAK diisi di sini.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->string('name'),
            'email' => $request->string('email'),
            'password_hash' => $request->string('password'),
        ]);

        event(new Registered($user));
        $user->sendEmailVerificationNotification();

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'user' => new AuthUserResource($user),
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
        ], 201);
    }

    /**
     * POST /login. PRD §11.2 "proteksi akses antarentitas" dimulai dari
     * sini: email tidak terdaftar dan password salah WAJIB menghasilkan
     * body dan status yang byte-identical — membedakannya membocorkan
     * keanggotaan email (user enumeration).
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email'))->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password_hash)) {
            return $this->invalidCredentialsResponse();
        }

        if ($user->status !== 'active') {
            return $this->invalidCredentialsResponse();
        }

        $token = JWTAuth::fromUser($user);

        $user->forceFill(['last_login_at' => now()])->save();

        AuditLog::record(
            actorId: $user->id,
            actorType: 'user',
            action: 'auth.login',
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
     * Satu-satunya tempat yang menulis pesan gagal login. Dua jalur
     * gagal di login() wajib memanggil method ini supaya body & status
     * tidak pernah bisa menyimpang satu karakter pun.
     */
    private function invalidCredentialsResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Email atau kata sandi salah.',
        ], 401);
    }

    /**
     * POST /logout. Invalidate token (dimasukkan ke blacklist) — token
     * lama tidak bisa dipakai lagi meski belum expired.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = Auth::guard('api')->user();

        try {
            JWTAuth::invalidate(JWTAuth::parseToken()->getToken());
        } catch (JWTException) {
            // Token sudah tidak valid/tidak ada — logout tetap dianggap berhasil.
        }

        if ($user) {
            AuditLog::record(
                actorId: $user->id,
                actorType: 'user',
                action: 'auth.logout',
                subjectType: 'users',
                subjectId: $user->id,
                ipHash: $this->ipHash($request),
            );
        }

        return response()->json(['message' => 'Logout berhasil.']);
    }

    /**
     * POST /refresh. Token lama diinvalidasi, token baru diterbitkan —
     * tidak ada jalur yang memperpanjang token lama di tempat.
     */
    public function refresh(): JsonResponse
    {
        try {
            $token = JWTAuth::parseToken()->refresh();
        } catch (JWTException) {
            return response()->json(['message' => 'Token tidak valid.'], 401);
        }

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
        ]);
    }

    /**
     * GET /me. `impersonator` terisi hanya untuk sesi "masuk sebagai"
     * (claim `imp` yang lolos validasi guard), dan web memakainya untuk
     * banner penyamaran. Hanya nama dan email: pengguna yang akunnya
     * dibuka berhak tahu siapa yang membukanya.
     */
    public function me(Request $request): JsonResponse
    {
        $impersonator = Impersonation::currentImpersonator();

        return response()->json([
            'user' => new AuthUserResource($request->user()),
            'impersonator' => $impersonator === null ? null : [
                'name' => $impersonator->name,
                'email' => $impersonator->email,
            ],
        ]);
    }

    /**
     * POST /email/verify/{id}/{hash}. Dipanggil halaman web
     * `/verifikasi-email`, bukan dibuka langsung dari email. Signed URL bawaan Laravel
     * (Illuminate\Auth\Notifications\VerifyEmail) — tidak menulis ulang
     * mekanisme tanda tangan sendiri (CLAUDE.md "Jangan bangun dari
     * nol").
     */
    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        // Relatif — lihat AppServiceProvider::verifyEmailUrl() untuk alasannya.
        if (! $request->hasValidRelativeSignature()) {
            return response()->json(['message' => 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.'], 403);
        }

        // Dikunci bersama `AccountController::changeEmail()`: tanpa itu,
        // tautan alamat lama bisa mengonfirmasi alamat baru yang disimpan
        // di antara pemeriksaan hash dan penulisan.
        $matches = DB::transaction(function () use ($id, $hash): bool {
            $user = User::query()->lockForUpdate()->findOrFail($id);

            if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
                return false;
            }

            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            return true;
        });

        if (! $matches) {
            return response()->json(['message' => 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.'], 403);
        }

        return response()->json(['message' => 'Email berhasil diverifikasi.']);
    }

    /**
     * POST /email/resend — kirim ulang tautan verifikasi ke user yang
     * sedang login. Rate-limited (lihat routes/api.php).
     */
    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email sudah terverifikasi.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Tautan verifikasi telah dikirim.']);
    }

    /**
     * POST /password/forgot. Response identik baik email ada maupun
     * tidak di sistem — PasswordBroker bawaan Laravel sudah membedakan
     * INVALID_USER vs RESET_LINK_SENT secara internal, tapi balasan ke
     * klien sengaja TIDAK meneruskan perbedaan itu (anti user
     * enumeration, sama alasan dengan login()).
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'Jika email terdaftar, tautan reset kata sandi telah dikirim.',
        ]);
    }

    /**
     * POST /password/reset.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password_hash' => $password])->save();
                $user->setRememberToken(Str::random(60));

                // Reset lewat email juga mencabut semua sesi: orang biasanya
                // mereset karena lupa ATAU karena curiga akunnya dipakai orang
                // lain. Lihat App\Auth\VersionedJwtGuard.
                $user->increment('password_version');

                AuditLog::record(
                    actorId: $user->id,
                    actorType: 'user',
                    action: 'auth.password_reset',
                    subjectType: 'users',
                    subjectId: $user->id,
                );
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Token reset kata sandi tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        return response()->json(['message' => 'Kata sandi berhasil diubah.']);
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
