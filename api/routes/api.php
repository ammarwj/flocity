<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\EntityController as AdminEntityController;
use App\Http\Controllers\Api\Admin\RegionController as AdminRegionController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\EntityController;
use App\Http\Controllers\Api\EntityLinkController;
use App\Http\Controllers\Api\EntityLocationController;
use App\Http\Controllers\Api\EntityMediaController;
use App\Http\Controllers\Api\EntityMemberController;
use App\Http\Controllers\Api\EntityQrController;
use App\Http\Controllers\Api\EntityVerificationController;
use App\Http\Controllers\Api\RegionController;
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
 * Dashboard entitas (docs/api-contract.md §6 "Dashboard entitas").
 * `{entity}` di-resolve `Entity::resolveRouteBindingQuery()` — menerima
 * slug ATAU ulid di parameter yang sama (lihat docblock method itu
 * untuk alasan dua jalur dipertahankan: test baseline `EntityIsolationTest`
 * dkk memakai slug, kontrak §3 menetapkan ulid untuk dashboard).
 *
 * Isolasi antarentitas (CLAUDE.md) ditegakkan `$this->authorize()` lewat
 * `EntityPolicy`/`EntityMemberPolicy` di SETIAP method controller yang
 * menerima `{entity}` — bukan di sini. `index` adalah satu-satunya yang
 * tidak butuh authorize per baris karena sumbernya sudah
 * `accessibleEntities()` scope.
 */
Route::middleware('auth:api')->group(function (): void {
    Route::get('/entities', [EntityController::class, 'index']);
    Route::post('/entities', [EntityController::class, 'store']);
    Route::get('/entities/{entity}', [EntityController::class, 'show']);
    Route::put('/entities/{entity}', [EntityController::class, 'update']);
    Route::post('/entities/{entity}/publish', [EntityController::class, 'publish']);
    Route::post('/entities/{entity}/unpublish', [EntityController::class, 'unpublish']);

    Route::get('/entities/{entity}/location', [EntityLocationController::class, 'show']);
    Route::put('/entities/{entity}/location', [EntityLocationController::class, 'update']);

    Route::get('/entities/{entity}/links', [EntityLinkController::class, 'show']);
    Route::put('/entities/{entity}/links', [EntityLinkController::class, 'update']);

    Route::get('/entities/{entity}/members', [EntityMemberController::class, 'index']);
    Route::post('/entities/{entity}/members', [EntityMemberController::class, 'store']);
    Route::delete('/entities/{entity}/members', [EntityMemberController::class, 'destroy']);
    Route::put('/entities/{entity}/members/{memberUlid}/permissions', [EntityMemberController::class, 'setPermission']);
    Route::delete('/entities/{entity}/members/{memberUlid}/permissions', [EntityMemberController::class, 'clearPermission']);
});

/**
 * Direktori & profil publik, kategori, wilayah berjenjang — TANPA
 * token (docs/api-contract.md §6 "Publik"; PRD §19 poin 3–4). Sengaja
 * di luar grup `auth:api` mana pun, sama alasan docblock lama di sini
 * sebelum ditulis ulang: guard global yang dipasang sembarangan
 * mengunci direktori dari pengunjung anonim.
 */
Route::get('/directory', [DirectoryController::class, 'index']);
Route::get('/entities/{slug}/public', [DirectoryController::class, 'show']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/regions/provinces', [RegionController::class, 'provinces']);
Route::get('/regions/provinces/{code}/regencies', [RegionController::class, 'regencies']);
Route::get('/regions/regencies/{code}/districts', [RegionController::class, 'districts']);
Route::get('/regions/districts/{code}/villages', [RegionController::class, 'villages']);

/**
 * Galeri media & QR Code entitas (api-contract.md §6 "Dashboard
 * entitas"). Grup TERPISAH dari grup `auth:api` di atas — param di
 * sini sengaja `{ulid}`/`{mediaUlid}` dan di-resolve manual di
 * controller (lihat `EntityMediaController::resolveEntity()`), bukan
 * route-model-binding implisit, supaya tidak bertabrakan dengan
 * `Entity::getRouteKeyName()` yang menjawab `slug`.
 */
Route::middleware('auth:api')->prefix('entities/{ulid}')->group(function (): void {
    Route::post('/media', [EntityMediaController::class, 'store']);
    Route::delete('/media/{mediaUlid}', [EntityMediaController::class, 'destroy']);
    Route::get('/qr', [EntityQrController::class, 'show']);
});

/**
 * Admin platform (docs/api-contract.md §6 "Admin platform"). Gerbang
 * pertama: `auth:api` (401 kalau tidak ada/rusak token), lalu
 * `platform.staff` (403 kalau bukan staf platform — pengelola entitas
 * biasa berhenti di sini, tidak pernah lolos ke permission check).
 * Permission spesifik dan guard super-admin-only sesudahnya ada di
 * Policy/Service, bukan di route ini.
 */
Route::prefix('admin')->middleware(['auth:api', 'platform.staff'])->group(function (): void {
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::put('/users/{user:ulid}/status', [AdminUserController::class, 'updateStatus']);
    Route::put('/users/{user:ulid}/platform-role', [AdminUserController::class, 'updatePlatformRole']);
    Route::put('/users/{user:ulid}/permissions', [AdminUserController::class, 'setPermission']);
    Route::delete('/users/{user:ulid}/permissions', [AdminUserController::class, 'clearPermission']);

    Route::get('/entities', [AdminEntityController::class, 'index']);
    Route::put('/entities/{entity:ulid}/status', [AdminEntityController::class, 'updateStatus']);

    Route::get('/categories', [AdminCategoryController::class, 'index']);
    Route::post('/categories', [AdminCategoryController::class, 'store']);
    Route::put('/categories/{category:slug}', [AdminCategoryController::class, 'update']);

    Route::get('/verifications', [EntityVerificationController::class, 'index']);
    Route::put('/verifications/{entity:ulid}', [EntityVerificationController::class, 'update']);

    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    Route::put('/regions/{level}/{code}', [AdminRegionController::class, 'updateName']);
});
