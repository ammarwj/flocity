<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\Account\InvitationController;
use App\Http\Controllers\Api\AdController;
use App\Http\Controllers\Api\Admin\AdvertisementController as AdminAdvertisementController;
use App\Http\Controllers\Api\Admin\AdvertiserController as AdminAdvertiserController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\DiscountCodeController as AdminDiscountCodeController;
use App\Http\Controllers\Api\Admin\EntityController as AdminEntityController;
use App\Http\Controllers\Api\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Api\Admin\FeatureController as AdminFeatureController;
use App\Http\Controllers\Api\Admin\FooterLinkController as AdminFooterLinkController;
use App\Http\Controllers\Api\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\Admin\PaymentSettingsController as AdminPaymentSettingsController;
use App\Http\Controllers\Api\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Api\Admin\PublicServiceCategoryController as AdminPublicServiceCategoryController;
use App\Http\Controllers\Api\Admin\PublicServiceController as AdminPublicServiceController;
use App\Http\Controllers\Api\Admin\PublicServiceReportController as AdminPublicServiceReportController;
use App\Http\Controllers\Api\Admin\RegionController as AdminRegionController;
use App\Http\Controllers\Api\Admin\SiteBrandingController as AdminSiteBrandingController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\ImpersonationController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutQuoteController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\EntityAdvertisementController;
use App\Http\Controllers\Api\EntityAnalyticsController;
use App\Http\Controllers\Api\EntityArticleController;
use App\Http\Controllers\Api\EntityBusinessCardController;
use App\Http\Controllers\Api\EntityCatalogController;
use App\Http\Controllers\Api\EntityController;
use App\Http\Controllers\Api\EntityCustomCtaController;
use App\Http\Controllers\Api\EntityDescriptionController;
use App\Http\Controllers\Api\EntityFormController;
use App\Http\Controllers\Api\EntityLinkController;
use App\Http\Controllers\Api\EntityLocationController;
use App\Http\Controllers\Api\EntityMediaController;
use App\Http\Controllers\Api\EntityMemberController;
use App\Http\Controllers\Api\EntityOpeningHoursController;
use App\Http\Controllers\Api\EntityPageController;
use App\Http\Controllers\Api\EntityPromoController;
use App\Http\Controllers\Api\EntityQrController;
use App\Http\Controllers\Api\EntityVerificationController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\FooterLinkController;
use App\Http\Controllers\Api\FormSubmissionController;
use App\Http\Controllers\Api\InvitationLinkController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\InvoicePaymentController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ProfileEventController;
use App\Http\Controllers\Api\PublicArticleController;
use App\Http\Controllers\Api\PublicFormController;
use App\Http\Controllers\Api\PublicServiceCategoryController;
use App\Http\Controllers\Api\PublicServiceController;
use App\Http\Controllers\Api\PublicServiceReportController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\SiteBrandingController;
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
 * Rate limit pakai `throttle:<nama-limiter>` ke named limiter yang
 * didaftarkan `AppServiceProvider::registerRateLimiters()`, BUKAN
 * `throttle:<max>,<menit>` literal lagi (audit keamanan 2026-12-10,
 * Phase 3 — lihat docblock `registerRateLimiters()` untuk alasan
 * mengikat: bentuk literal berbagi SATU bucket per IP di seluruh
 * route pada domain yang sama).
 */
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('auth:api');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api');
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:api');
    // "Masuk sebagai": mengakhiri sesi penyamaran. Memulainya ada di grup admin.
    Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth:api');

    Route::post('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware('throttle:auth-verify')
        ->name('verification.verify');
    Route::post('/email/resend', [AuthController::class, 'resendVerification'])
        ->middleware(['auth:api', 'throttle:auth-resend']);

    Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-password-forgot');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-password-reset');
});

/*
 * Akun milik pemilik token (nama & kata sandi). Tanpa id di URL. Limiter
 * dikunci per akun, lihat AppServiceProvider::registerRateLimiters().
 */
Route::prefix('account')->middleware('auth:api')->group(function (): void {
    Route::put('/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:account-profile');
    Route::put('/email', [AccountController::class, 'changeEmail'])->middleware(['not.impersonating', 'throttle:account-email']);
    Route::put('/password', [AccountController::class, 'changePassword'])->middleware(['not.impersonating', 'throttle:account-password']);
    Route::post('/initial-password', [AccountController::class, 'setInitialPassword'])->middleware(['not.impersonating', 'throttle:account-password']);
});

/*
 * Undangan pengelola dari sisi orang yang diundang. Tanpa id entitas di
 * URL: setiap query bermula dari pemilik token (lihat docblock
 * InvitationController). Terima dan tolak adalah persetujuan pribadi,
 * jadi ditolak saat super admin sedang "masuk sebagai" pengguna.
 */
/*
 * Tautan undangan dari email. `show` dan `complete` publik (pemegang
 * tautan belum punya kata sandi); `accept` untuk akun lama yang sudah
 * masuk. Limiter per IP: tanpa akun, satu-satunya kunci yang ada.
 */
Route::prefix('invitation-links')->middleware('throttle:invitation-links')->group(function (): void {
    Route::get('/{token}', [InvitationLinkController::class, 'show']);
    Route::post('/{token}/complete', [InvitationLinkController::class, 'complete']);
    Route::post('/{token}/accept', [InvitationLinkController::class, 'accept'])->middleware(['auth:api', 'not.impersonating']);
});

Route::prefix('invitations')->middleware(['auth:api', 'throttle:account-invitations'])->group(function (): void {
    Route::get('/', [InvitationController::class, 'index']);
    Route::post('/{invitation}/accept', [InvitationController::class, 'accept'])->middleware('not.impersonating');
    Route::delete('/{invitation}', [InvitationController::class, 'decline'])->middleware('not.impersonating');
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
    // Undangan mengirim email dan bisa membuat akun: dibatasi per akun.
    Route::post('/entities/{entity}/members', [EntityMemberController::class, 'store'])->middleware('throttle:entity-invite');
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
 *
 * `throttle:public-services-search` di `/directory` — audit keamanan
 * 2026-12-10 menemukan endpoint ini TIDAK PERNAH diberi throttle sama
 * sekali sejak Phase 1, satu-satunya endpoint FTS publik tanpa batas.
 * Limiter yang sama dengan `/public-services` sengaja dipakai ulang:
 * keduanya "baca daftar publik lewat FTS/filter", biaya query yang
 * sebanding, bukan dua aturan bisnis berbeda.
 */
Route::get('/directory', [DirectoryController::class, 'index'])->middleware('throttle:public-services-search');
Route::get('/directory/areas', [DirectoryController::class, 'areas'])->middleware('throttle:public-services-search');
// Limiter iklan, bukan limiter pencarian: baris sponsor tidak memakan jatah direktori.
Route::get('/directory/featured', [DirectoryController::class, 'featured'])->middleware('throttle:ads-public');

/**
 * Phase 4 Tahap 7 — slot iklan PUBLIK (docs/phase4-progress.md §0.7),
 * tanpa token. Blok TERPISAH dari `/directory`: direktori dan pencarian
 * tidak memuat iklan. Semua limiter BERNAMA (nol throttle tak bernama).
 * `click` mengalihkan ke tujuan yang dibaca dari database, tidak pernah
 * dari parameter request.
 */
Route::get('/ads', [AdController::class, 'index'])->middleware('throttle:ads-public');
Route::get('/ads/{ulid}/click', [AdController::class, 'click'])
    ->middleware('throttle:ads-click')
    ->name('ads.click');
Route::post('/ads/{ulid}/impression', [AdController::class, 'impression'])
    ->middleware('throttle:ads-impression')
    ->name('ads.impression');
Route::get('/entities/{slug}/public', [DirectoryController::class, 'show']);

/**
 * Artikel entitas — PUBLIK, tanpa token (Phase 4 Tahap 3,
 * docs/phase4-progress.md). Di luar grup `auth:api` mana pun, sama
 * alasan `/directory` di atas (PRD §19 poin 3–4). **Nol endpoint
 * pencarian kedua di sini** (§0.0e) — artikel dicari HANYA dengan
 * membuka profilnya, bukan lewat `?q=`.
 *
 * Bersarang di bawah `/public`, BUKAN `/entities/{slug}/articles`
 * (audit keamanan 2026-12-11). Bentuk yang lama BERTABRAKAN dengan
 * `GET /entities/{ulid}/articles` milik dashboard: Laravel mencocokkan
 * route sesuai urutan pendaftaran, dan route publik ini terdaftar
 * LEBIH DULU, jadi daftar artikel dashboard tidak pernah terjangkau —
 * ULID masuk ke `{slug}`, entitasnya tidak ditemukan, 404. Akibat
 * keamanannya lebih halus daripada akibat fungsionalnya:
 * `EntityArticlePolicy::viewAny()` pada jalur itu jadi KODE MATI, dan
 * test IDOR yang hanya menerima "403 atau 404" hijau karena 404 dari
 * route publik — bukan karena gate-nya jalan. Dipisah lewat BENTUK
 * path, bukan lewat urutan pendaftaran: urutan yang benar tidak
 * terlihat salah saat seseorang memindahkan satu baris nanti.
 */
Route::get('/sitemap/articles', [PublicArticleController::class, 'sitemap'])
    ->middleware('throttle:public-articles');
Route::get('/entities/{slug}/public/articles', [PublicArticleController::class, 'index'])
    ->middleware('throttle:public-articles');
Route::get('/entities/{slug}/public/articles/{articleSlug}', [PublicArticleController::class, 'show'])
    ->middleware('throttle:public-articles');
// Sub halaman profil, publik. Daftarnya ikut di `/entities/{slug}/public`.
Route::get('/entities/{slug}/public/pages/{pageSlug}', [EntityPageController::class, 'showPublic'])
    ->middleware('throttle:public-articles');
/**
 * Formulir kustom entitas — PUBLIK/ANONIM (Phase 4 Tahap 5). Hanya dua
 * rute: susunan field dan kirim. TIDAK ADA rute publik yang membaca
 * kiriman, termasuk hitungannya (§0.5 poin 1) — dibuktikan dari
 * `route:list` di `FormSubmissionLeakProbeTest`.
 *
 * `throttle:forms-submit` LIMITER BERNAMA, per IP pengunjung (bukan
 * `throttle:N,M` literal — audit Phase 3: throttle tak bernama
 * berbagi SATU bucket per IP dengan route lain dan mematikan login
 * untuk semua orang). Web WAJIB meneruskan IP pengunjung
 * (`web/lib/client-ip.ts`), kalau tidak API hanya melihat IP proses
 * Next dan batasnya terasa global.
 */
Route::get('/entities/{slug}/forms/{formSlug}', [PublicFormController::class, 'show'])
    ->middleware('throttle:public-forms');
Route::post('/entities/{slug}/forms/{formSlug}/submissions', [PublicFormController::class, 'store'])
    ->middleware('throttle:forms-submit');
Route::get('/categories', [CategoryController::class, 'index']);
/**
 * FAQ beranda — PUBLIK tanpa token (PRD §8.7 dikelola admin, §19 poin 3
 * informasi dasar terbuka). Yang membaca section ini justru pengunjung
 * yang belum punya akun.
 */
Route::get('/faqs', [FaqController::class, 'index']);
/**
 * Media sosial, kontak, dan tautan lain di footer halaman publik.
 * PUBLIK tanpa token: footer tampil ke setiap pengunjung.
 */
Route::get('/footer-links', [FooterLinkController::class, 'index']);
/**
 * Logo & favicon situs. PUBLIK tanpa token: tampil di setiap halaman.
 */
Route::get('/site-branding', [SiteBrandingController::class, 'show']);
Route::get('/plans', [PlanController::class, 'index']);
Route::get('/regions/provinces', [RegionController::class, 'provinces']);
Route::get('/regions/provinces/{code}/regencies', [RegionController::class, 'regencies']);
Route::get('/regions/regencies/{code}/districts', [RegionController::class, 'districts']);
Route::get('/regions/districts/{code}/villages', [RegionController::class, 'villages']);

/**
 * Layanan publik (docs/phase3-progress.md Tahap 2) — PUBLIK tanpa
 * token, PRD §5.6 + §19 poin 3: informasi layanan publik gratis dan
 * tanpa login. Sengaja di LUAR grup `auth:api` mana pun, sama alasan
 * `/directory` di atas. `throttle:public-services-search` pada
 * `index` DAN `show` — FTS + trigram pada query acak dari anonim
 * adalah permintaan mahal, bukan perlindungan brute force; `show`
 * ditambahkan audit keamanan 2026-12-10 (sebelumnya TANPA throttle
 * sama sekali) karena lookup ulid/slug tanpa batas tetap bisa
 * dipakai enumerasi/DoS murah dari anonim walau query-nya sendiri
 * ringan — 60/menit sama dengan `index` supaya tidak ada dua aturan
 * untuk "baca satu/baca banyak" data yang sama.
 */
Route::get('/public-services', [PublicServiceController::class, 'index'])->middleware('throttle:public-services-search');
Route::get('/public-services/categories', [PublicServiceCategoryController::class, 'index']);
Route::get('/public-services/{slugOrUlid}', [PublicServiceController::class, 'show'])
    ->middleware('throttle:public-services-search');

/**
 * Laporan warga "nomor ini salah" (docs/phase3-progress.md Tahap 6) —
 * ANONIM, tanpa token. `throttle:public-services-reports` (3/10 menit
 * per IP, named limiter sejak audit 2026-12-10 — lihat
 * `AppServiceProvider::registerRateLimiters()`) — longgar untuk warga
 * yang melaporkan dua layanan, ketat untuk skrip. TIDAK ADA rute
 * publik yang MEMBACA laporan, hanya `store`.
 */
Route::post('/public-services/{slug}/reports', [PublicServiceReportController::class, 'store'])
    ->middleware('throttle:public-services-reports');

/**
 * Ingest kejadian profil (Phase 4 Tahap 6, docs/phase4-progress.md
 * §0.6) — PUBLIK, tanpa token. `throttle:analytics-ingest` LIMITER
 * BERNAMA (60/menit per IP pengunjung). Tidak ada rute publik yang
 * MEMBACA kejadian, hanya `store`.
 */
Route::post('/entities/{slug}/events', [ProfileEventController::class, 'store'])
    ->middleware('throttle:analytics-ingest');

/**
 * Galeri media & QR Code entitas (api-contract.md §6 "Dashboard
 * entitas"). Grup TERPISAH dari grup `auth:api` di atas — param di
 * sini sengaja `{ulid}`/`{mediaUlid}` dan di-resolve manual di
 * controller (lihat `EntityMediaController::resolveEntity()`), bukan
 * route-model-binding implisit, supaya tidak bertabrakan dengan
 * `Entity::getRouteKeyName()` yang menjawab `slug`.
 */
Route::middleware('auth:api')->prefix('entities/{ulid}')->group(function (): void {
    Route::post('/media', [EntityMediaController::class, 'store'])
        ->middleware('throttle:entity-upload');

    /*
     * Phase 4 Tahap 4 — galeri lanjutan (docs/phase4-progress.md).
     * `reorder` WAJIB didaftarkan SEBELUM `{mediaUlid}` — keduanya PUT
     * di segmen yang sama, dan Laravel mencocokkan route sesuai urutan
     * pendaftaran; terbalik akan membuat `reorder` dicocokkan sebagai
     * `{mediaUlid} = "reorder"` dan tidak pernah sampai ke method yang
     * benar (persis catatan `catalog/reorder` di bawah).
     *
     * `throttle:entity-write` — limiter BERNAMA, sama
     * dengan katalog/artikel (audit keamanan 2026-12-11): 60/menit per
     * akun, bukan IP. Rute `store`/`destroy` lama Phase 1 TIDAK diubah
     * limiternya di sini kecuali `store` yang sekarang dikunci
     * `entity-upload` (sudah ada, dipakai katalog/artikel untuk rute
     * upload gambar) — sebelumnya `/media` POST mendarat TANPA
     * throttle apa pun, kelas temuan yang sama dengan audit
     * 2026-12-11 pada katalog/artikel.
     */
    Route::put('/media/reorder', [EntityMediaController::class, 'reorder'])
        ->middleware('throttle:entity-write');
    Route::put('/media/{mediaUlid}', [EntityMediaController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/media/{mediaUlid}', [EntityMediaController::class, 'destroy'])
        ->middleware('throttle:entity-write');
    Route::get('/qr', [EntityQrController::class, 'show']);

    /*
     * Phase 4 Tahap 2 — katalog produk & layanan (docs/phase4-progress.md).
     * `reorder` (dan `layout`) WAJIB didaftarkan SEBELUM `{itemUlid}` — keduanya PUT
     * di segmen yang sama, dan Laravel mencocokkan route sesuai urutan
     * pendaftaran; terbalik akan membuat `reorder` dicocokkan sebagai
     * `{itemUlid} = "reorder"` dan tidak pernah sampai ke method yang
     * benar.
     */
    Route::get('/catalog', [EntityCatalogController::class, 'index']);
    Route::post('/catalog', [EntityCatalogController::class, 'store'])
        ->middleware('throttle:entity-write');
    Route::put('/catalog/reorder', [EntityCatalogController::class, 'reorder'])
        ->middleware('throttle:entity-write');
    Route::put('/catalog/layout', [EntityCatalogController::class, 'updateLayout'])
        ->middleware('throttle:entity-write');
    Route::put('/catalog/{itemUlid}', [EntityCatalogController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/catalog/{itemUlid}', [EntityCatalogController::class, 'destroy'])
        ->middleware('throttle:entity-write');
    Route::post('/catalog/{itemUlid}/image', [EntityCatalogController::class, 'image'])
        ->middleware('throttle:entity-upload');

    // Jam buka, semua paket.
    Route::put('/hours', [EntityOpeningHoursController::class, 'update'])
        ->middleware('throttle:entity-write');

    // Deskripsi lengkap di profil (fitur paket `full_description`).
    Route::put('/description', [EntityDescriptionController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/description', [EntityDescriptionController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    // Tombol khusus di kepala profil (fitur paket `custom_cta`).
    Route::put('/cta', [EntityCustomCtaController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/cta', [EntityCustomCtaController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    // Sub halaman profil (fitur paket `subpages`). `reorder` sebelum `{pageUlid}`.
    // Simpan memakai POST karena multipart.
    Route::get('/pages', [EntityPageController::class, 'index']);
    Route::post('/pages', [EntityPageController::class, 'store'])
        ->middleware('throttle:entity-upload');
    Route::put('/pages/reorder', [EntityPageController::class, 'reorder'])
        ->middleware('throttle:entity-write');
    Route::post('/pages/{pageUlid}', [EntityPageController::class, 'update'])
        ->middleware('throttle:entity-upload');
    Route::delete('/pages/{pageUlid}', [EntityPageController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    // Banner sponsor buatan pemilik (jatah paket `sponsor_banners`), tayang sesudah disetujui admin.
    Route::get('/advertisements', [EntityAdvertisementController::class, 'index']);
    Route::post('/advertisements', [EntityAdvertisementController::class, 'store'])
        ->middleware('throttle:entity-upload');
    Route::post('/advertisements/{adUlid}', [EntityAdvertisementController::class, 'update'])
        ->middleware('throttle:entity-upload');
    Route::delete('/advertisements/{adUlid}', [EntityAdvertisementController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    // Banner promo (fitur paket `promo_features`). POST karena multipart.
    Route::post('/promo', [EntityPromoController::class, 'save'])
        ->middleware('throttle:entity-upload');
    Route::delete('/promo', [EntityPromoController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    // Kartu nama (fitur paket `business_card`). POST karena multipart.
    Route::get('/business-card', [EntityBusinessCardController::class, 'show']);
    Route::post('/business-card', [EntityBusinessCardController::class, 'save'])
        ->middleware('throttle:entity-upload');
    Route::delete('/business-card', [EntityBusinessCardController::class, 'destroy'])
        ->middleware('throttle:entity-write');

    /*
     * Phase 4 Tahap 3 — artikel & publikasi (docs/phase4-progress.md).
     * `publish`/`unpublish` WAJIB didaftarkan SEBELUM `{articleUlid}`
     * generik TIDAK ada di sini (beda dari `catalog/reorder` vs
     * `{itemUlid}`, tidak ada tabrakan bentuk) — tetap didaftarkan
     * berurutan logis: CRUD dulu, aksi status sesudah.
     */
    Route::get('/articles', [EntityArticleController::class, 'index']);
    Route::post('/articles', [EntityArticleController::class, 'store'])
        ->middleware('throttle:entity-write');
    // Sebelum `{articleUlid}`, alasan yang sama dengan `catalog/layout`.
    Route::put('/articles/layout', [EntityArticleController::class, 'updateLayout'])
        ->middleware('throttle:entity-write');
    Route::put('/articles/{articleUlid}', [EntityArticleController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/articles/{articleUlid}', [EntityArticleController::class, 'destroy'])
        ->middleware('throttle:entity-write');
    Route::post('/articles/{articleUlid}/publish', [EntityArticleController::class, 'publish'])
        ->middleware('throttle:entity-write');
    Route::post('/articles/{articleUlid}/unpublish', [EntityArticleController::class, 'unpublish'])
        ->middleware('throttle:entity-write');
    Route::post('/articles/{articleUlid}/image', [EntityArticleController::class, 'image'])
        ->middleware('throttle:entity-upload');

    /*
     * Phase 4 Tahap 5 — form builder & kiriman formulir
     * (docs/phase4-progress.md). Dua gerbang berbeda jenis:
     *   - `forms/*` (perancang)  → izin `entity.forms.manage`
     *   - `submissions` BACA     → izin `entity.forms.submissions.view`
     *   - `submissions` HAPUS    → KEPEMILIKAN (owner), bukan izin
     * Seluruhnya di `EntityFormPolicy`/`FormSubmissionPolicy`.
     */
    /*
     * Phase 4 Tahap 6 — statistik entitas. Izin `entity.analytics.view`
     * + gate paket `basic_analytics`/`analytics_history_days`
     * (`EntityAnalyticsController`). Hanya MEMBACA agregat harian.
     */
    Route::get('/analytics', [EntityAnalyticsController::class, 'show'])
        ->middleware('throttle:analytics-read');

    Route::put('/contact-form', [EntityFormController::class, 'contact'])
        ->middleware('throttle:entity-write');
    Route::get('/forms', [EntityFormController::class, 'index']);
    Route::post('/forms', [EntityFormController::class, 'store'])
        ->middleware('throttle:entity-write');
    Route::put('/forms/{formUlid}', [EntityFormController::class, 'update'])
        ->middleware('throttle:entity-write');
    Route::delete('/forms/{formUlid}', [EntityFormController::class, 'destroy'])
        ->middleware('throttle:entity-write');
    Route::put('/forms/{formUlid}/fields', [EntityFormController::class, 'fields'])
        ->middleware('throttle:entity-write');
    Route::get('/forms/{formUlid}/submissions', [FormSubmissionController::class, 'index']);
    // Ekspor CSV — hak OWNER (bukan izin), limiter bernama, audit beraktor + jumlah baris.
    Route::get('/forms/{formUlid}/submissions/export', [FormSubmissionController::class, 'export'])
        ->middleware('throttle:forms-export');
    Route::delete('/forms/{formUlid}/submissions', [FormSubmissionController::class, 'destroyMany'])
        ->middleware('throttle:entity-write');

    /*
     * Phase 2 Tahap 4 — checkout langganan (PRD §7.2). Gate
     * `SubscriptionPolicy::subscribe()` (`entity.subscription.manage`)
     * dipanggil di controller, bukan di sini. 403 untuk entitas orang
     * lain, bukan 404 (api-contract.md §403 vs 404) — konteks dashboard,
     * sama seperti `/media` di atas.
     */
    /*
     * `throttle:subscription-write` ditambahkan audit keamanan
     * 2026-12-09, dijadikan named limiter 2026-12-10 (lihat
     * `AppServiceProvider::registerRateLimiters()` — bentuk literal
     * lama berbagi bucket dengan route lain di domain yang sama).
     * Tanpa itu, 25 request berurutan dari satu owner menghasilkan 25
     * invoice `pending` permanen DAN 25 transaksi Snap di Midtrans —
     * satu akun yang sah bisa jadi penguat beban ke gateway pembayaran
     * kita sendiri dan memenuhi tabel tagihan (PRD §11.2 rate
     * limiting). 10/menit jauh di atas perilaku manusia yang membeli
     * langganan.
     */
    Route::post('/checkout', [SubscriptionCheckoutController::class, 'store'])
        ->middleware('throttle:subscription-write');

    /*
     * Harga, kredit upgrade prorata, dan yang harus dibayar per paket x
     * periode (keputusan user 2026-12-23). Gate sama dengan `/checkout`.
     * Di-throttle sejak kode diskon: `?code=` bisa dipakai menebak kode.
     */
    Route::get('/checkout-quotes', [CheckoutQuoteController::class, 'index'])
        ->middleware('throttle:checkout-quotes');

    /*
     * Phase 2 Tahap 5 — lihat & jadwalkan/batalkan penurunan paket.
     * Gate sama dengan `/checkout`: `SubscriptionPolicy::subscribe()`.
     *
     * `throttle:subscription-write` pada POST/DELETE ditambahkan audit
     * keamanan 2026-12-09, dijadikan named limiter 2026-12-10 — SAMA
     * limiter dengan `/checkout` (sengaja: keduanya "tulisan langganan
     * oleh pemilik entitas", bukan dua aturan terpisah). Downgrade
     * memang BUKAN pembayaran dan tidak memanggil Midtrans — tapi
     * aplikasi ini TIDAK punya throttle default (`bootstrap/app.php`
     * tidak memasang `throttle:api` ke grup `api`), jadi "cukup
     * throttle default aplikasi" berarti tanpa batas apa pun. Terbukti
     * lewat serangan nyata: 35 POST dalam 1 detik → 35× 200, 35 baris
     * `subscription_history` + 35 baris `audit_logs`, nol 429. Dua
     * tabel yang justru harus bisa dibaca saat insiden bisa dipenuhi
     * satu owner yang sah — dan `subscription_history` adalah data
     * yang Tahap 7 tampilkan ke user sendiri.
     *
     * GET sengaja TIDAK di-throttle: ia tidak menulis apa pun dan
     * dashboard memanggilnya tiap kali halaman dibuka.
     */
    Route::get('/subscription', [SubscriptionController::class, 'show']);
    Route::post('/subscription/downgrade', [SubscriptionController::class, 'store'])
        ->middleware('throttle:subscription-write');
    Route::delete('/subscription/downgrade', [SubscriptionController::class, 'destroy'])
        ->middleware('throttle:subscription-write');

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
 * Kiriman formulir — satu kiriman by ULID-nya. Di LUAR grup
 * `entities/{ulid}` dengan sengaja (pola yang sama dengan
 * `/invoices/{ulid}`): isolasi ditegakkan `FormSubmissionPolicy` dari
 * `entity_id` BARIS kiriman, bukan dari bentuk URL. BACA = izin
 * `submissions.view`; HAPUS = owner saja (§0.0f).
 */
Route::middleware('auth:api')->group(function (): void {
    Route::get('/submissions/{ulid}', [FormSubmissionController::class, 'show']);
    Route::delete('/submissions/{ulid}', [FormSubmissionController::class, 'destroy'])
        ->middleware('throttle:entity-write');
});

/**
 * Notifikasi pembayaran Midtrans — PUBLIK SEPENUHNYA, di luar SEMUA
 * grup `auth:api` (docs/phase2-progress.md Tahap 4). Midtrans tidak
 * punya token kita; yang mengotentikasi request ini adalah
 * `signature_key` di dalam payload, diverifikasi
 * `MidtransSignatureVerifier` sebelum apa pun diproses.
 *
 * `throttle:midtrans-webhook` (named limiter sejak 2026-12-10)
 * SENDIRI, bukan limit auth: Midtrans sah mengirim beberapa
 * notifikasi per menit (beberapa order sekaligus, plus notifikasi
 * berulang yang memang perilaku normalnya), jadi limit 5/menit
 * seperti endpoint login akan membuang notifikasi yang sah. 60/menit
 * cukup longgar untuk itu dan tetap memblokir banjir payload karangan.
 *
 * Terdaftar sengaja sebagai rute publik di `PublicRouteNoGuardTest`
 * supaya audit keamanan berikutnya tidak membacanya sebagai kebocoran.
 */
Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'])
    ->middleware('throttle:midtrans-webhook');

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
 * Lanjutkan pembayaran atau ganti metode bayar invoice yang masih
 * menunggu. Limiter sama dengan `/checkout`: keduanya memanggil Midtrans.
 */
Route::middleware(['auth:api', 'throttle:subscription-write'])
    ->post('/invoices/{ulid}/payment', [InvoicePaymentController::class, 'store']);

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
    Route::post('/users', [AdminUserController::class, 'store']);
    Route::get('/users/{user:ulid}/permissions', [AdminUserController::class, 'permissions']);
    Route::put('/users/{user:ulid}/status', [AdminUserController::class, 'updateStatus']);
    Route::put('/users/{user:ulid}/platform-role', [AdminUserController::class, 'updatePlatformRole']);
    Route::put('/users/{user:ulid}/permissions', [AdminUserController::class, 'setPermission']);
    Route::delete('/users/{user:ulid}/permissions', [AdminUserController::class, 'clearPermission']);
    // Super admin saja, gate di UserPolicy::impersonate (keputusan user 2026-12-23).
    Route::post('/users/{user:ulid}/impersonate', [ImpersonationController::class, 'start']);

    Route::get('/entities', [AdminEntityController::class, 'index']);
    Route::put('/entities/{entity:ulid}/status', [AdminEntityController::class, 'updateStatus']);

    Route::get('/categories', [AdminCategoryController::class, 'index']);
    Route::post('/categories', [AdminCategoryController::class, 'store']);
    Route::put('/categories/{category:slug}', [AdminCategoryController::class, 'update']);

    Route::get('/faqs', [AdminFaqController::class, 'index']);
    Route::post('/faqs', [AdminFaqController::class, 'store']);
    Route::put('/faqs/{faq:ulid}', [AdminFaqController::class, 'update']);
    Route::delete('/faqs/{faq:ulid}', [AdminFaqController::class, 'destroy']);

    // Tautan footer (media sosial, kontak). Gate `footer_links.manage` di controller.
    Route::get('/footer-links', [AdminFooterLinkController::class, 'index']);
    Route::post('/footer-links', [AdminFooterLinkController::class, 'store']);
    Route::put('/footer-links/{footerLink:ulid}', [AdminFooterLinkController::class, 'update']);
    Route::delete('/footer-links/{footerLink:ulid}', [AdminFooterLinkController::class, 'destroy']);

    Route::get('/verifications', [EntityVerificationController::class, 'index']);
    Route::put('/verifications/{entity:ulid}', [EntityVerificationController::class, 'update']);

    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    Route::get('/regions/{level}', [AdminRegionController::class, 'index'])
        ->whereIn('level', ['provinces', 'regencies', 'districts', 'villages']);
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

    /*
     * Setelan pembayaran tanpa deploy (finish URL Snap). Super admin
     * saja, dicek di controller; lihat docblock
     * `Admin\PaymentSettingsController`.
     */
    /*
     * Kode diskon checkout paket (keputusan user 2026-12-23). Gate
     * `discount_codes.manage` di controller. Tanpa DELETE: kode yang
     * tidak dipakai lagi dimatikan.
     */
    Route::get('/discount-codes', [AdminDiscountCodeController::class, 'index']);
    Route::post('/discount-codes', [AdminDiscountCodeController::class, 'store']);
    Route::get('/discount-codes/{discountCode:ulid}', [AdminDiscountCodeController::class, 'show']);
    Route::put('/discount-codes/{discountCode:ulid}', [AdminDiscountCodeController::class, 'update']);

    Route::get('/settings/payment', [AdminPaymentSettingsController::class, 'show']);
    Route::put('/settings/payment', [AdminPaymentSettingsController::class, 'update']);

    // Logo & favicon situs. Super admin saja, dicek di controller.
    Route::get('/settings/branding', [AdminSiteBrandingController::class, 'show']);
    Route::post('/settings/branding/{asset}', [AdminSiteBrandingController::class, 'store'])->whereIn('asset', ['logo', 'favicon']);
    Route::delete('/settings/branding/{asset}', [AdminSiteBrandingController::class, 'destroy'])->whereIn('asset', ['logo', 'favicon']);

    /*
     * Phase 3 Tahap 3 (docs/phase3-progress.md) — admin CRUD layanan
     * publik + verifikasi + terbitkan. Gate spesifik
     * (`public_services.manage`/`public_services.publish`) ada di
     * `PublicServicePolicy`, dicek di controller — route hanya
     * menyaring staf platform lewat `platform.staff` di atas, sama
     * seperti grup admin lain.
     */
    Route::get('/public-services', [AdminPublicServiceController::class, 'index']);
    Route::post('/public-services', [AdminPublicServiceController::class, 'store']);
    Route::get('/public-services/{publicService:ulid}', [AdminPublicServiceController::class, 'show']);
    Route::put('/public-services/{publicService:ulid}', [AdminPublicServiceController::class, 'update']);
    Route::delete('/public-services/{publicService:ulid}', [AdminPublicServiceController::class, 'destroy']);
    Route::post('/public-services/{publicService:ulid}/publish', [AdminPublicServiceController::class, 'publish']);
    Route::post('/public-services/{publicService:ulid}/unpublish', [AdminPublicServiceController::class, 'unpublish']);
    Route::post('/public-services/{publicService:ulid}/verify', [AdminPublicServiceController::class, 'verify']);

    Route::get('/public-service-categories', [AdminPublicServiceCategoryController::class, 'index']);
    Route::post('/public-service-categories', [AdminPublicServiceCategoryController::class, 'store']);
    Route::put('/public-service-categories/{publicServiceCategory:slug}', [AdminPublicServiceCategoryController::class, 'update']);
    Route::delete('/public-service-categories/{publicServiceCategory:slug}', [AdminPublicServiceCategoryController::class, 'destroy']);

    /*
     * Phase 3 Tahap 6 (docs/phase3-progress.md) — antrean moderasi
     * laporan warga. Gate `public_services.manage` (BUKAN permission
     * baru, BUKAN `publish`) di `PublicServiceReportPolicy` — gerbang
     * pertama tetap `platform.staff` di atas, sama grup admin lain.
     */
    Route::get('/public-service-reports', [AdminPublicServiceReportController::class, 'index']);
    Route::get('/public-service-reports/{publicServiceReport:ulid}', [AdminPublicServiceReportController::class, 'show']);
    Route::post('/public-service-reports/{publicServiceReport:ulid}/handle', [AdminPublicServiceReportController::class, 'handle']);

    /*
     * Phase 4 Tahap 7 — iklan dikelola admin platform manual. Gerbang
     * pertama `platform.staff` (grup ini), kedua `AdvertiserPolicy` /
     * `AdvertisementPolicy` (`ads.manage` / `ads.publish`). Limiter bernama.
     */
    Route::get('/advertisers', [AdminAdvertiserController::class, 'index']);
    Route::post('/advertisers', [AdminAdvertiserController::class, 'store'])->middleware('throttle:ads-admin-write');
    Route::get('/advertisers/{advertiser:ulid}', [AdminAdvertiserController::class, 'show']);
    Route::put('/advertisers/{advertiser:ulid}', [AdminAdvertiserController::class, 'update'])->middleware('throttle:ads-admin-write');
    Route::delete('/advertisers/{advertiser:ulid}', [AdminAdvertiserController::class, 'destroy'])->middleware('throttle:ads-admin-write');

    Route::get('/advertisements', [AdminAdvertisementController::class, 'index']);
    Route::post('/advertisements', [AdminAdvertisementController::class, 'store'])->middleware('throttle:ads-admin-write');
    Route::get('/advertisements/{advertisement:ulid}', [AdminAdvertisementController::class, 'show']);
    Route::put('/advertisements/{advertisement:ulid}', [AdminAdvertisementController::class, 'update'])->middleware('throttle:ads-admin-write');
    Route::delete('/advertisements/{advertisement:ulid}', [AdminAdvertisementController::class, 'destroy'])->middleware('throttle:ads-admin-write');
    Route::post('/advertisements/{advertisement:ulid}/image', [AdminAdvertisementController::class, 'image'])->middleware('throttle:ads-admin-upload');
    Route::post('/advertisements/{advertisement:ulid}/publish', [AdminAdvertisementController::class, 'publish'])->middleware('throttle:ads-admin-write');
    Route::post('/advertisements/{advertisement:ulid}/reject', [AdminAdvertisementController::class, 'reject'])->middleware('throttle:ads-admin-write');
    Route::post('/advertisements/{advertisement:ulid}/pause', [AdminAdvertisementController::class, 'pause'])->middleware('throttle:ads-admin-write');
    Route::get('/advertisements/{advertisement:ulid}/stats', [AdminAdvertisementController::class, 'stats']);
});
