<?php

namespace App\Providers;

use App\Policies\InvoicePolicy;
use App\Policies\SubscriptionPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * Ability `subscribe` didaftarkan EKSPLISIT ke
         * `SubscriptionPolicy`, bukan diserahkan ke penemuan policy
         * otomatis Laravel.
         *
         * Alasannya mengikat: penemuan otomatis memetakan model
         * `Entity` ke `EntityPolicy`, dan `EntityPolicy` TIDAK punya
         * method `subscribe`. Gate yang tidak menemukan method-nya
         * menolak SEMUANYA — jadi tanpa baris ini checkout membalas 403
         * bagi owner yang sah, dan 403-nya terlihat benar di test
         * penolakan (itu yang membuat kesalahan ini mahal: separuh
         * assert-nya tetap hijau).
         *
         * Mendaftarkannya lewat `Gate::define` juga yang membuat
         * `EntityPolicy::before()` TIDAK ikut berjalan di sini — dan
         * itu memang yang diinginkan: staf platform ber-`entities.manage`
         * tidak boleh checkout atas nama entitas orang lain (lihat
         * docblock `SubscriptionPolicy`).
         */
        Gate::define('subscribe', [SubscriptionPolicy::class, 'subscribe']);

        /*
         * Phase 2 Tahap 7 — daftar invoice SATU entitas. Alasan yang
         * sama dengan `subscribe` di atas: `viewAnyForEntity` menerima
         * `Entity`, bukan `Invoice`, jadi penemuan policy otomatis
         * (`Invoice` → `InvoicePolicy`) tidak pernah cocok dengan
         * signature-nya. `view(Invoice $invoice)` di bawah TETAP lewat
         * penemuan otomatis karena parameternya `Invoice` — hanya
         * ability ini yang butuh pendaftaran eksplisit.
         */
        Gate::define('viewAnyInvoicesForEntity', [InvoicePolicy::class, 'viewAnyForEntity']);

        // Tautan reset password mengarah ke halaman WEB (Next.js), bukan
        // route Laravel bernama `password.reset` yang tidak ada di API
        // ini — formulir reset dirender di flocity.id, API hanya
        // menerima POST /password/reset. Lihat CLAUDE.md "Tata letak
        // monorepo": web dan api hanya berkontrak lewat HTTP.
        ResetPassword::createUrlUsing(function ($notifiable, string $token): string {
            $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

            return "{$frontendUrl}/reset-password?token={$token}&email=".urlencode($notifiable->getEmailForPasswordReset());
        });

        $this->registerRateLimiters();
    }

    /**
     * Audit keamanan 2026-12-10 (Phase 3) — SATU-SATUNYA tempat batas
     * rate limit didefinisikan. `routes/api.php` memakai
     * `throttle:<nama-limiter>`, BUKAN lagi `throttle:<max>,<menit>`
     * literal.
     *
     * Alasan mengikat: `throttle:<max>,<menit>` TANPA nama limiter
     * memakai `ThrottleRequests::resolveRequestSignature()` bawaan —
     * `sha1($route->getDomain().'|'.$request->ip())` — yang TIDAK
     * menyertakan nama/URI route sama sekali. Akibatnya SEMUA route
     * yang memakai bentuk literal itu (login, register, laporan warga,
     * pencarian layanan publik, checkout, dst) berbagi SATU bucket
     * counter per IP di domain yang sama: 5 request anonim ke
     * `/api/public-services` bisa menghabiskan kuota yang sama dipakai
     * `/api/auth/login` untuk IP itu. Dibuktikan lewat test pembanding
     * di `NamedRateLimiterIsolationTest`.
     *
     * SETIAP limiter di bawah memanggil `->by($request->ip())` secara
     * EKSPLISIT. Tanpa itu, `Limit::perMinute()` membalas key default
     * `''` (lihat `Illuminate\Cache\RateLimiting\Limit::perMinute()`),
     * dan `ThrottleRequests::handleRequestUsingNamedLimiter()` mengunci
     * key hanya dari `$limiterName.$limit->key` — TANPA IP sama sekali
     * kalau `key` kosong. Itu bukan "per-IP yang lemah", itu SATU
     * bucket GLOBAL untuk SEMUA pengunjung di limiter bernama itu,
     * lebih parah dari bug yang diperbaiki di atas.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('auth-login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('auth-verify', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth-resend', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('auth-password-forgot', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('auth-password-reset', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        /*
         * `/public-services` (index), `/public-services/{slugOrUlid}`
         * (show), DAN `/directory` berbagi limiter yang sama SENGAJA —
         * ketiganya adalah "baca daftar/satu entri publik lewat FTS
         * atau lookup" dengan biaya query yang sebanding, bukan tiga
         * aturan bisnis berbeda.
         */
        RateLimiter::for('public-services-search', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('public-services-reports', function (Request $request) {
            return Limit::perMinutes(10, 3)->by($request->ip());
        });

        RateLimiter::for('subscription-write', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('midtrans-webhook', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });
    }
}
