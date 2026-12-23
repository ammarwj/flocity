<?php

use App\Exceptions\FeatureLimitException;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\RejectImpersonation;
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
            'not.impersonating' => RejectImpersonation::class,
        ]);

        // Akun hasil undangan yang masih memakai kata sandi awal hanya
        // boleh membuat kata sandi baru. Di grup `api`, bukan per rute,
        // supaya rute baru otomatis ikut terkunci.
        $middleware->api(append: [EnsurePasswordChanged::class]);

        /*
         * Tanpa `trustProxies`, `$request->ip()` SELALU membalas IP
         * nginx (reverse proxy), bukan IP pengunjung sungguhan —
         * karena Laravel mengabaikan header `X-Forwarded-For` dari
         * proxy yang tidak dipercaya. Akibatnya SETIAP rate limit
         * per-IP (`throttle:5,1` login, `throttle:3,10` laporan warga
         * Tahap 6, dkk) jadi EFEKTIF GLOBAL di production di belakang
         * nginx: satu pengunjung memakai limit, lalu SEMUA pengunjung
         * lain ikut terkena 429 sampai jendela waktu habis. Bug ini
         * ada sejak Phase 1, baru ketahuan lewat audit `qa` Phase 3
         * karena di dev (tanpa proxy) limiter tetap terlihat benar.
         *
         * `TRUSTED_PROXIES` dari env (lihat `.env.example`), BUKAN
         * hardcode `'*'` permanen di kode — nilai production harus
         * IP/CIDR nginx yang sebenarnya, bukan "percaya semua".
         *
         * PERINGATAN KERAS, bukan basa-basi: mempercayai proxy itu
         * AMAN HANYA KALAU port API benar-benar SELALU diakses lewat
         * proxy yang menulis ulang header `X-Forwarded-For` tersebut,
         * dan TIDAK PERNAH terjangkau langsung dari internet. Kalau
         * port API (mis. 8000/9000) pernah terbuka langsung ke
         * internet tanpa lewat nginx, `trustProxies(at: '*')`
         * MEMBALIK rate limit jadi BISA DILEWATI SIAPA SAJA dengan
         * satu header `X-Forwarded-For` palsu per request — bukan
         * memperbaiki bug, malah membuka bypass baru yang lebih
         * parah. Verifikasi "port API tidak terekspos langsung dari
         * internet" adalah tugas `devops` saat deploy, BUKAN sesuatu
         * yang sudah diverifikasi oleh perubahan ini.
         *
         * SENGAJA tidak mengirim argumen `at:` di sini. Closure ini
         * jalan SANGAT awal di siklus boot — sebelum service `config`
         * terdaftar di container (`LoadConfiguration` belum berjalan)
         * — jadi memanggil `config('trustedproxy.proxies')` di sini
         * melempar `BindingResolutionException: Target class [config]
         * does not exist` dan proses PHP mati sebelum sempat melayani
         * satu request pun. `TrustProxies::at()` yang TIDAK dipanggil
         * membuat middleware jatuh ke `config('trustedproxy.proxies')`
         * SAAT REQUEST BERJALAN (lihat
         * `Illuminate\Http\Middleware\TrustProxies::setTrustedProxyIpAddresses()`),
         * saat config sudah pasti ter-load — itu jalur yang dipakai di
         * sini, bukan jalur `at:` yang dievaluasi saat boot.
         */
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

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
