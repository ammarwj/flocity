<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\EntityController;
use Illuminate\Support\Facades\Route;

/**
 * Guard JWT (`auth:api`) dipasang HANYA pada grup yang butuh login, tidak
 * pernah di middleware global `api` (CLAUDE.md "Stack" — "guard global
 * yang dipasang sembarangan akan mengunci direktori dari pengunjung
 * anonim"). `/directory` dan endpoint publik lain di luar grup ini
 * sengaja tidak tersentuh middleware auth sama sekali.
 *
 * Rate limit pakai `throttle:<max>,<menit>` bawaan Laravel (RateLimiter),
 * bukan implementasi sendiri. Angka dan alasannya ada di laporan
 * tugas — intinya: cukup ketat untuk brute force/spam, cukup longgar
 * untuk pengguna yang salah ketik sekali dua kali.
 */
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('auth:api');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api');
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:api');

    Route::post('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware('throttle:10,1')
        ->name('verification.verify');
    Route::post('/email/resend', [AuthController::class, 'resendVerification'])
        ->middleware(['auth:api', 'throttle:3,1']);

    Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
});

/**
 * Route minimal, khusus untuk membuktikan EntityPolicy bekerja lewat
 * HTTP (lihat tugas test #5a). Belum lengkap — tidak ada form request,
 * resource, atau middleware auth tambahan di luar yang dibutuhkan test
 * ini. Dashboard entitas sungguhan Phase 1 menulis ulang controller ini.
 */
Route::middleware('auth:api')->group(function (): void {
    Route::get('/entities/{entity}', [EntityController::class, 'show']);
    Route::put('/entities/{entity}', [EntityController::class, 'update']);
});

Route::get('/directory', [EntityController::class, 'index']);
