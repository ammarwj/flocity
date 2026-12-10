<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\EntityController as AdminEntityController;
use App\Http\Controllers\Api\Admin\FeatureController as AdminFeatureController;
use App\Http\Controllers\Api\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\Admin\PlanController as AdminPlanController;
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
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\SubscriptionCheckoutController;
use App\Http\Controllers\Api\SubscriptionController;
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
Route::get('/plans', [PlanController::class, 'index']);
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

    /*
     * Phase 2 Tahap 4 — checkout langganan (PRD §7.2). Gate
     * `SubscriptionPolicy::subscribe()` (`entity.subscription.manage`)
     * dipanggil di controller, bukan di sini. 403 untuk entitas orang
     * lain, bukan 404 (api-contract.md §403 vs 404) — konteks dashboard,
     * sama seperti `/media` di atas.
     */
    /*
     * `throttle:10,1` ditambahkan audit keamanan 2026-12-09. Tanpa itu,
     * 25 request berurutan dari satu owner menghasilkan 25 invoice
     * `pending` permanen DAN 25 transaksi Snap di Midtrans — satu akun
     * yang sah bisa jadi penguat beban ke gateway pembayaran kita
     * sendiri dan memenuhi tabel tagihan (PRD §11.2 rate limiting).
     * 10/menit jauh di atas perilaku manusia yang membeli langganan.
     */
    Route::post('/checkout', [SubscriptionCheckoutController::class, 'store'])
        ->middleware('throttle:10,1');

    /*
     * Phase 2 Tahap 5 — lihat & jadwalkan/batalkan penurunan paket.
     * Gate sama dengan `/checkout`: `SubscriptionPolicy::subscribe()`.
     *
     * `throttle:10,1` pada POST/DELETE ditambahkan audit keamanan
     * 2026-12-09. Downgrade memang BUKAN pembayaran dan tidak memanggil
     * Midtrans — tapi aplikasi ini TIDAK punya throttle default
     * (`bootstrap/app.php` tidak memasang `throttle:api` ke grup `api`),
     * jadi "cukup throttle default aplikasi" berarti tanpa batas apa
     * pun. Terbukti lewat serangan nyata: 35 POST dalam 1 detik →
     * 35× 200, 35 baris `subscription_history` + 35 baris `audit_logs`,
     * nol 429. Dua tabel yang justru harus bisa dibaca saat insiden
     * bisa dipenuhi satu owner yang sah — dan `subscription_history`
     * adalah data yang Tahap 7 tampilkan ke user sendiri.
     *
     * GET sengaja TIDAK di-throttle: ia tidak menulis apa pun dan
     * dashboard memanggilnya tiap kali halaman dibuka.
     */
    Route::get('/subscription', [SubscriptionController::class, 'show']);
    Route::post('/subscription/downgrade', [SubscriptionController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::delete('/subscription/downgrade', [SubscriptionController::class, 'destroy'])
        ->middleware('throttle:10,1');

    /*
     * Phase 2 Tahap 7 — riwayat langganan & invoice, READ-ONLY. Gate
     * SAMA dengan `/subscription` di atas (`SubscriptionPolicy::subscribe()`),
     * dan `/invoices` gatenya `InvoicePolicy::viewAnyForEntity()` yang
     * membaca permission ENTITAS yang sama (`entity.subscription.manage`)
     * — bukan dua aturan berbeda untuk data yang berdekatan. TIDAK
     * di-throttle: keduanya hanya GET, tidak menulis apa pun.
     */
    Route::get('/subscription/history', [SubscriptionController::class, 'history']);
    Route::get('/invoices', [InvoiceController::class, 'index']);
});

/**
 * Notifikasi pembayaran Midtrans — PUBLIK SEPENUHNYA, di luar SEMUA
 * grup `auth:api` (docs/phase2-progress.md Tahap 4). Midtrans tidak
 * punya token kita; yang mengotentikasi request ini adalah
 * `signature_key` di dalam payload, diverifikasi
 * `MidtransSignatureVerifier` sebelum apa pun diproses.
 *
 * `throttle:60,1` SENDIRI, bukan limit auth: Midtrans sah mengirim
 * beberapa notifikasi per menit (beberapa order sekaligus, plus
 * notifikasi berulang yang memang perilaku normalnya), jadi limit 5/menit
 * seperti endpoint login akan membuang notifikasi yang sah. 60/menit
 * cukup longgar untuk itu dan tetap memblokir banjir payload karangan.
 *
 * Terdaftar sengaja sebagai rute publik di `PublicRouteNoGuardTest`
 * supaya audit keamanan berikutnya tidak membacanya sebagai kebocoran.
 */
Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'])
    ->middleware('throttle:60,1');

/**
 * Detail SATU invoice (Phase 2 Tahap 7). Di LUAR grup `entities/{ulid}`
 * di atas dengan sengaja: invoice punya identifier sendiri (`ulid`) dan
 * dua jalan masuk yang bukan keduanya "milik satu entitas yang
 * dipanggil dari URL" — staf platform ber-`payments.view` tidak tahu
 * atau tidak perlu tahu `ulid` entitasnya untuk membuka invoice yang
 * sedang diselidiki. Isolasi tetap ditegakkan `InvoicePolicy::view()`
 * di controller, bukan oleh bentuk URL-nya.
 */
Route::middleware('auth:api')->get('/invoices/{ulid}', [InvoiceController::class, 'show']);

/**
 * Unduh invoice sebagai PDF (keputusan user 2026-12-10, menutup
 * docs/phase2-progress.md Tahap 7 poin 2). Gate SAMA dengan rute di
 * atas, `InvoicePolicy::view()` — lihat docblock
 * `InvoiceController::downloadPdf()`. Non-JSON KEDUA setelah QR Code.
 */
Route::middleware('auth:api')->get('/invoices/{ulid}/pdf', [InvoiceController::class, 'downloadPdf']);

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

    /*
     * Phase 2 Tahap 3 (docs/phase2-progress.md) — admin CRUD paket,
     * fitur, dan batas "tanpa deploy" (PRD §2.2 aturan 4). Gate
     * spesifik (`plans.view`/`plans.manage`) ada di `PlanPolicy`/
     * `FeatureController`, bukan di route ini — route hanya menyaring
     * staf platform lewat `platform.staff` di atas, sama seperti grup
     * admin lain.
     */
    Route::get('/plans', [AdminPlanController::class, 'index']);
    Route::post('/plans', [AdminPlanController::class, 'store']);
    Route::put('/plans/{plan:ulid}', [AdminPlanController::class, 'update']);
    Route::put('/plans/{plan:ulid}/features', [AdminPlanController::class, 'syncFeatures']);

    Route::get('/features', [AdminFeatureController::class, 'index']);
    Route::post('/features', [AdminFeatureController::class, 'store']);
    Route::put('/features/{feature:ulid}', [AdminFeatureController::class, 'update']);

    /*
     * Phase 2 Tahap 7 (PRD §8.6) — daftar seluruh transaksi & detail
     * invoice untuk staf platform. Gate `payments.view`, diperiksa
     * manual di controller (pola `AuditLogController`). SENGAJA tidak
     * ada `PUT`/`PATCH` yang mengubah status jadi `paid` — rute itu
     * TIDAK ADA sama sekali, bukan ditolak Policy (CLAUDE.md
     * "Pembayaran": admin tidak boleh mengubah pending jadi paid tanpa
     * bukti sah, dan prosedurnya belum ada).
     */
    Route::get('/payments', [AdminPaymentController::class, 'index']);
    Route::get('/payments/invoices/{ulid}', [AdminPaymentController::class, 'showInvoice']);
});
