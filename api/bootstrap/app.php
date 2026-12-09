<?php

use App\Exceptions\FeatureLimitException;
use App\Http\Middleware\EnsurePlatformStaff;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'platform.staff' => EnsurePlatformStaff::class,
        ]);

        /*
         * Aplikasi ini API-only: tidak ada route bernama `login`.
         *
         * Default Laravel membuat `Authenticate` middleware mengarahkan
         * tamu ke route `login`, dan karena route itu tidak ada,
         * SETIAP endpoint privat yang dipanggil tanpa token membalas
         * **500 "Route [login] not defined"** alih-alih 401. Klien tidak
         * bisa membedakan "perlu masuk" dari "server rusak", dan
         * monitoring production akan penuh 500 palsu.
         *
         * Diperbaiki di sini, BUKAN di `withExceptions`: redirect
         * terjadi di dalam middleware, sebelum exception sampai ke
         * handler — handler `AuthenticationException` di bawah tidak
         * pernah terpanggil untuk kasus ini.
         *
         * Bug ini ada sejak Phase 1 dan tersembunyi karena
         * `APP_DEBUG=true` membuat semua error terlihat sama berisiknya.
         * Terbukti lewat request nyata 2026-12-09.
         */
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * Pesan 403 dan 404 dalam bahasa Indonesia untuk pengguna
         * nonteknis (docs/api-contract.md §2, CLAUDE.md "label dalam
         * bahasa user nonteknis").
         *
         * Tanpa ini, `$this->authorize()` membalas "This action is
         * unauthorized." — kalimat framework yang muncul apa adanya di
         * antarmuka pemilik warung dan kepala sekolah.
         *
         * Pesannya SENGAJA tidak menyebut apa yang kurang. "Anda bukan
         * anggota entitas ini" dan "izin Anda tidak mencakup aksi ini"
         * adalah dua fakta berbeda tentang data orang lain, dan
         * membedakannya lewat pesan error adalah kebocoran yang pelan.
         */
        /*
         * DUA kelas exception, bukan satu. `$this->authorize()` di
         * controller melempar `AuthorizationException`, TAPI Laravel
         * mengubahnya jadi `AccessDeniedHttpException` sebelum sampai
         * ke render — jadi menangani yang pertama saja tidak pernah
         * berlaku. Terbukti lewat request nyata: pesan framework
         * berbahasa Inggris tetap lolos sampai keduanya ditangani.
         */
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Anda tidak berhak melakukan tindakan ini.',
            ], 403);
        });

        /*
         * 401 untuk request tanpa token yang sah.
         *
         * Tanpa handler ini, `AuthenticationException` di aplikasi
         * API-only mencoba redirect ke route bernama `login` yang tidak
         * ada, dan hasilnya **500 "Route [login] not defined"** —
         * bukan 401. Setiap endpoint privat membalas 500 ke pemanggil
         * tanpa token: klien tidak bisa membedakan "perlu login" dari
         * "server rusak", dan monitoring akan penuh 500 palsu.
         *
         * Bug ini ADA SEBELUM perubahan exception handler ini
         * (dibuktikan dengan menjalankan request yang sama tanpa
         * perubahan tersebut) dan tersembunyi karena `APP_DEBUG=true`
         * membuat semua error terlihat sama berisiknya.
         */
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Silakan masuk untuk melanjutkan.',
            ], 401);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Data yang diminta tidak ditemukan.',
            ], 404);
        });

        /*
         * 403 + `feature` + `limit` — bentuk khusus gate PAKET
         * (docs/phase2-progress.md §0.4). Beda dari 403 izin/role polos
         * di atas: body ini SELALU menyebut `feature`, body izin TIDAK
         * PERNAH menyebutnya. Frontend membedakan dua 403 ini dari
         * ada-tidaknya key itu, bukan dari angka status.
         */
        $exceptions->render(function (FeatureLimitException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json($e->toArray(), 403);
        });
    })->create();
