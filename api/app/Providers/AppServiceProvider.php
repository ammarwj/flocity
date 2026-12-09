<?php

namespace App\Providers;

use App\Policies\InvoicePolicy;
use App\Policies\SubscriptionPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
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
    }
}
