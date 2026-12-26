<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangeEmailRequest;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\SetInitialPasswordRequest;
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
     * PUT /account/profile. Hanya nama (email: `changeEmail`).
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
     * PUT /account/email. Hanya selama email belum dikonfirmasi: untuk
     * membetulkan salah ketik saat mendaftar. Tautan konfirmasi lama mati
     * sendiri karena hash-nya dihitung dari alamat lama.
     *
     * Email dikirim di dalam transaksi supaya kegagalan mengirim tidak
     * meninggalkan akun dengan alamat baru tanpa tautan.
     */
    public function changeEmail(ChangeEmailRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            // Dikunci: tautan lama bisa dibuka tepat saat alamat diganti.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);

            if ($user->hasVerifiedEmail()) {
                abort(409, 'Email ini sudah dikonfirmasi dan tidak bisa diganti.');
            }

            $from = $user->email;
            $user->forceFill(['email' => $request->validated('email')])->save();

            AuditLog::record(
                actorId: $user->id,
                actorType: 'user',
                action: 'auth.email_changed',
                subjectType: 'users',
                subjectId: $user->id,
                changes: ['from' => $from, 'to' => $user->email],
                ipHash: ($ip = $request->ip()) ? hash('sha256', $ip) : null,
            );

            $user->sendEmailVerificationNotification();

            return $user;
        });

        return response()->json([
            'message' => 'Email diganti. Tautan konfirmasi sudah dikirim.',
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
                'must_change_password' => false,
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

    /**
     * POST /api/account/initial-password — akun hasil undangan yang masuk
     * dengan kata sandi awal (`must_change_password`). Satu-satunya jalan
     * keluar dari kunci `EnsurePasswordChanged` selain tautan di email.
     * Akun biasa ditolak 409: mereka memakai `PUT /account/password`, yang
     * meminta kata sandi lama.
     */
    public function setInitialPassword(SetInitialPasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->must_change_password) {
            abort(409, 'Akun ini sudah punya kata sandi. Ganti lewat pengaturan akun.');
        }

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill([
                'password_hash' => $request->string('password'),
                'remember_token' => Str::random(60),
                'must_change_password' => false,
            ])->save();

            $user->increment('password_version');

            AuditLog::record(
                actorId: $user->id,
                actorType: 'user',
                action: 'auth.initial_password_set',
                subjectType: 'users',
                subjectId: $user->id,
                ipHash: ($ip = $request->ip()) ? hash('sha256', $ip) : null,
            );
        });

        try {
            JWTAuth::invalidate(JWTAuth::parseToken()->getToken());
        } catch (JWTException) {
            // Token lama tetap mati lewat password_version.
        }

        $user->refresh();

        return response()->json([
            'message' => 'Kata sandi berhasil dibuat.',
            'user' => new AuthUserResource($user),
            'access_token' => JWTAuth::fromUser($user),
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
        ]);
    }
}
