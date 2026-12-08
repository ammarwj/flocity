<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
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
