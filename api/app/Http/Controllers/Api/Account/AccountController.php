<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Akun milik user yang sedang login. Tidak ada id di URL: subjeknya
 * selalu pemilik token, jadi tidak ada permukaan IDOR.
 */
class AccountController extends Controller
{
    /**
     * PUT /account/profile. Hanya nama (email tidak bisa diubah, lihat
     * UpdateProfileRequest).
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill(['name' => $request->validated('name')])->save();

        return response()->json([
            'user' => new AuthUserResource($user),
        ]);
    }

    /**
     * PUT /account/password. Sesudah berhasil:
     *
     * - `password_version` naik, sehingga SEMUA token lama (perangkat
     *   lain, termasuk token yang dipakai request ini) ditolak
     *   VersionedJwtGuard;
     * - token request ini juga dimasukkan blacklist;
     * - token baru diterbitkan untuk perangkat ini supaya user tidak
     *   ter-logout dari tempat ia baru saja mengganti sandi.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('current_password'), $user->password_hash)) {
            throw ValidationException::withMessages([
                'current_password' => 'Kata sandi saat ini salah.',
            ]);
        }

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill([
                'password_hash' => $request->string('password'),
                'remember_token' => Str::random(60),
            ])->save();

            $user->increment('password_version');

            AuditLog::record(
                actorId: $user->id,
                actorType: 'user',
                action: 'auth.password_changed',
                subjectType: 'users',
                subjectId: $user->id,
                ipHash: ($ip = $request->ip()) ? hash('sha256', $ip) : null,
            );
        });

        try {
            JWTAuth::invalidate(JWTAuth::parseToken()->getToken());
        } catch (JWTException) {
            // Token tetap mati lewat password_version; blacklist hanya lapis kedua.
        }

        $user->refresh();
        $token = JWTAuth::fromUser($user);

        return response()->json([
            'message' => 'Kata sandi berhasil diubah. Sesi di perangkat lain sudah dikeluarkan.',
            'user' => new AuthUserResource($user),
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
        ]);
    }
}
