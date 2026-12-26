<?php

namespace App\Providers;

use App\Auth\VersionedJwtGuard;
use App\Policies\InvoicePolicy;
use App\Policies\SubscriptionPolicy;
use App\Support\FlocityMail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        ResetPassword::createUrlUsing(fn ($notifiable, string $token): string => self::resetUrl($notifiable, $token));

        // Tautan verifikasi email juga mengarah ke halaman WEB
        // (`/verifikasi-email`), bukan ke route API: route itu hanya
        // menerima POST, sedangkan klik di email selalu GET. Lihat
        // `verifyEmailUrl()` untuk alasan tanda tangan relatif.
        VerifyEmail::createUrlUsing(fn ($notifiable): string => self::verifyEmailUrl($notifiable));

        $this->registerAuthMail();
        $this->registerRateLimiters();
        $this->registerVersionedJwtGuard();
    }

    /**
     * Driver `jwt-versioned` = JWTGuard bawaan paket + pengecekan claim
     * `pwv` terhadap `users.password_version` (lihat VersionedJwtGuard).
     * Konstruksinya meniru `AbstractServiceProvider::extendAuthGuard()`
     * milik paket supaya TTL dan refresh request tetap sama perilakunya.
     */
    private function registerVersionedJwtGuard(): void
    {
        Auth::extend('jwt-versioned', function ($app, string $name, array $config) {
            $guard = new VersionedJwtGuard(
                $app['tymon.jwt'],
                $app['auth']->createUserProvider($config['provider']),
                $app['request'],
                $app['events'],
            );

            $guard->setTTL($config['ttl'] ?? $app->make('config')->get('jwt.ttl'));

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });
    }

    /** Satu-satunya penulis URL atur ulang sandi (dipakai createUrlUsing DAN email). */
    private static function resetUrl(object $notifiable, string $token): string
    {
        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

        return "{$frontendUrl}/atur-sandi?token={$token}&email=".urlencode($notifiable->getEmailForPasswordReset());
    }

    /**
     * Satu-satunya penulis URL verifikasi email.
     *
     * Tanda tangan RELATIF (path + `expires`), bukan absolut. Tanda tangan
     * absolut ikut menghitung skema dan host yang dilihat Laravel; di
     * production di balik nginx dengan `TRUSTED_PROXIES` kosong (default
     * yang disengaja sejak Phase 3) Laravel melihat `http://` sementara
     * URL ditandatangani dengan `https://` — setiap tautan akan ditolak.
     * Path + kedaluwarsa tetap dilindungi HMAC `APP_KEY`; yang dilepas
     * hanya host, dan host tidak membawa informasi apa pun di sini.
     *
     * Bagian-bagian URL API yang ditandatangani dipindah apa adanya ke
     * query halaman web; web menyusunnya kembali dan POST ke API.
     */
    private static function verifyEmailUrl(object $notifiable): string
    {
        $signed = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
            absolute: false,
        );

        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return rtrim((string) config('app.frontend_url'), '/').'/verifikasi-email?'.http_build_query([
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
            'expires' => $query['expires'] ?? '',
            'signature' => $query['signature'] ?? '',
        ]);
    }

    /**
     * Email verifikasi & atur ulang sandi memakai kerangka Flocity
     * (`App\Support\FlocityMail`), bukan template markdown bawaan Laravel
     * yang berbahasa Inggris. Tujuan tautannya TIDAK berubah di sini:
     * reset lewat `resetUrl()`, verifikasi lewat `verifyEmailUrl()`.
     */
    private function registerAuthMail(): void
    {
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            $minutes = (int) config('auth.verification.expire', 60);

            return FlocityMail::message([
                'subject' => 'Konfirmasi alamat email Anda di Flocity',
                'preheader' => 'Satu langkah lagi supaya akun Flocity Anda siap dipakai.',
                'heading' => 'Konfirmasi alamat email Anda',
                'paragraphs' => [
                    FlocityMail::greeting($notifiable),
                    'Terima kasih sudah mendaftar di Flocity. Tekan tombol di bawah untuk memastikan alamat ini benar milik Anda.',
                ],
                'action' => ['label' => 'Konfirmasi email', 'url' => $url],
                'note' => "Tautan ini berlaku {$minutes} menit. Kalau Anda tidak merasa mendaftar di Flocity, abaikan email ini.",
                'reason' => 'Anda menerima email ini karena alamat ini dipakai untuk mendaftar di Flocity.',
            ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $broker = (string) config('auth.defaults.passwords', 'users');
            $minutes = (int) config("auth.passwords.{$broker}.expire", 60);
            $url = self::resetUrl($notifiable, $token);

            return FlocityMail::message([
                'subject' => 'Atur ulang kata sandi Flocity Anda',
                'preheader' => "Tautan berlaku {$minutes} menit dan hanya bisa dipakai sekali.",
                'heading' => 'Atur ulang kata sandi',
                'paragraphs' => [
                    FlocityMail::greeting($notifiable),
                    'Ada permintaan untuk mengatur ulang kata sandi akun '.$notifiable->getEmailForPasswordReset().'. Tekan tombol di bawah untuk membuat kata sandi baru.',
                ],
                'action' => ['label' => 'Buat kata sandi baru', 'url' => $url],
                'note' => "Tautan ini berlaku {$minutes} menit dan hanya bisa dipakai sekali. Kalau bukan Anda yang meminta, abaikan email ini: kata sandi Anda tidak berubah.",
                'reason' => 'Anda menerima email ini karena ada permintaan atur ulang kata sandi untuk akun Flocity Anda.',
            ]);
        });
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
         * Ganti sandi dari dashboard: kunci per AKUN, bukan per IP. Route
         * ini di balik `auth:api`, jadi user selalu ada; dan IP yang
         * dilihat API bisa IP proses Next (lihat `TRUSTED_PROXIES`),
         * sehingga kunci per IP akan membuat satu bucket untuk semua
         * orang. Batas ini yang membuat menebak sandi lama dengan token
         * curian tidak praktis.
         */
        RateLimiter::for('account-password', function (Request $request) {
            return Limit::perMinute(5)->by('user:'.$request->user()?->getAuthIdentifier());
        });

        // Mengirim email ke alamat pilihan pengguna dan memeriksa kata sandi,
        // jadi batasnya per jam, bukan per menit.
        RateLimiter::for('account-email', function (Request $request) {
            return Limit::perHour(10)->by('user:'.$request->user()?->getAuthIdentifier());
        });

        RateLimiter::for('account-profile', function (Request $request) {
            return Limit::perMinute(20)->by('user:'.$request->user()?->getAuthIdentifier());
        });

        // Undangan pengelola milik pemanggil (GET daftar, terima, tolak).
        // Dikunci per akun, bukan per IP: API hanya melihat IP proses Next.
        // Tautan undangan dari email (publik). Token 64 karakter acak tidak
        // bisa ditebak; limiter ini menahan pengulangan, bukan tebakan.
        RateLimiter::for('invitation-links', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        // Mengundang mengirim email dan bisa membuat akun baru. Per akun,
        // supaya satu owner tidak bisa memakai Flocity untuk mengirim
        // email massal ke alamat sembarang.
        RateLimiter::for('entity-invite', function (Request $request) {
            return Limit::perHour(30)->by('user:'.$request->user()?->getAuthIdentifier());
        });

        RateLimiter::for('account-invitations', function (Request $request) {
            return Limit::perMinute(30)->by('user:'.$request->user()?->getAuthIdentifier());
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

        /*
         * Ekspor kiriman formulir (Phase 4, keputusan user 2026-12-17).
         * Limiter BERNAMA tersendiri: satu ekspor membaca hingga
         * `forms.export_max_rows` baris data pribadi warga sekaligus —
         * jauh lebih mahal dan lebih sensitif dari membaca satu
         * kiriman, jadi tidak boleh berbagi bucket `entity-write`.
         * Kunci = akun (bukan IP): aktornya pengelola ber-token, dan
         * IP web yang sama dipakai semua pengunjung.
         */
        RateLimiter::for('forms-export', function (Request $request) {
            return Limit::perMinutes(10, 5)->by('forms-export:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('subscription-write', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Kode diskon bisa ditebak lewat `?code=` di checkout-quotes
        // (2026-12-23). Per akun: halaman langganan memanggilnya sekali
        // per muat, 30/menit jauh di atas perilaku manusia.
        RateLimiter::for('checkout-quotes', function (Request $request) {
            return Limit::perMinute(30)->by('checkout-quotes:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('midtrans-webhook', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        /*
         * Phase 4 Tahap 2 — unggah gambar item katalog. Limiter
         * BERNAMA, bukan `throttle:60,1` literal (audit Phase 3: satu
         * bucket tak bernama per IP mematikan login untuk semua
         * pengunjung). Dikunci per AKUN (`$request->user()->id`), bukan
         * IP — route ini wajib `auth:api`, jadi user selalu ada; IP
         * tetap dipakai sebagai jaring pengaman kalau suatu hari route
         * ini dipindah ke luar guard tanpa limiter ini disesuaikan.
         */
        RateLimiter::for('entity-upload', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?? $request->ip());
        });

        /*
         * Audit keamanan 2026-12-11. Seluruh endpoint TULIS katalog &
         * artikel (Phase 4 Tahap 2–3) mendarat TANPA throttle apa pun —
         * dan aplikasi ini tidak punya throttle default di grup `api`
         * (`bootstrap/app.php`), jadi "tanpa throttle" berarti tanpa
         * batas. Terbukti: 40 `PUT /catalog/{itemUlid}` berturut-turut
         * semuanya 200, dan 40 `POST /articles/{ulid}/publish` atas
         * artikel yang SAMA menulis 40 baris `audit_logs`.
         *
         * Dikunci per AKUN, bukan IP: route-nya wajib `auth:api`, dan
         * mengunci per IP akan membuat satu kantor ber-NAT berbagi satu
         * kuota (pelajaran Phase 3 tentang bucket yang dibagi
         * sembarangan). 60/menit longgar untuk dashboard yang
         * mengirim satu request per klik urutkan, ketat untuk skrip.
         */
        RateLimiter::for('entity-write', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?? $request->ip());
        });

        /*
         * Audit keamanan 2026-12-11. Dua endpoint artikel PUBLIK
         * (anonim) juga mendarat tanpa throttle — temuan yang persis
         * sama dengan `/directory` dan `/public-services` di audit
         * Phase 3, di permukaan baru. Per IP, sama seperti
         * `public-services-search`.
         *
         * CATATAN yang mengikat tahap web berikutnya: begitu halaman
         * artikel di-SSR Next.js, fetch-nya WAJIB meneruskan IP
         * pengunjung lewat `web/lib/client-ip.ts`. Tanpa itu API hanya
         * melihat IP proses Next dan seluruh pengunjung berbagi satu
         * kuota — bug yang gejalanya "rate limit terasa global".
         */
        /*
         * Phase 4 Tahap 5 — formulir kustom, permukaan ANONIM yang
         * menyimpan data pribadi warga. LIMITER BERNAMA per IP
         * pengunjung. Dua jendela, dengan key BERBEDA (`m:`/`d:`) —
         * dua `Limit` dengan key sama berbagi satu penghitung cache
         * (kunci dari nama limiter + key) dan jendela yang kedua
         * mengabaikan yang pertama.
         *
         * 5 per 10 menit cukup untuk warga yang mengisi dua-tiga
         * formulir, terlalu sempit untuk skrip; 30 per hari menahan
         * skrip yang sabar. Rate limit saja belum mencegah spam dari
         * banyak IP — tidak ada CAPTCHA (dependensi pihak ketiga di
         * halaman publik); itu keputusan baru kalau spam nyata muncul.
         */
        RateLimiter::for('forms-submit', function (Request $request) {
            $ip = (string) $request->ip();

            return [
                Limit::perMinutes(10, 5)->by('m:'.$ip),
                Limit::perDay(30)->by('d:'.$ip),
            ];
        });

        RateLimiter::for('public-forms', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('public-articles', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        /*
         * Analitik (Phase 4 Tahap 6). Ingest PUBLIK: per IP pengunjung
         * (web meneruskan IP lewat X-Forwarded-For). Pembaca dashboard:
         * per akun.
         */
        RateLimiter::for('analytics-ingest', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('analytics-read', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?? $request->ip());
        });

        /*
         * Phase 4 Tahap 7 — iklan. Semua BERNAMA. Klik dan impresi
         * dibatasi per (IP, iklan): satu pengunjung yang menekan tombol
         * seribu kali tidak menggelembungkan statistik pengiklan, dan
         * satu IP yang menembak satu iklan tidak menghabiskan jatah klik
         * iklan lain. Admin dibatasi per akun.
         */
        RateLimiter::for('ads-public', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('ads-click', function (Request $request) {
            return [
                Limit::perMinute(60)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('ad:'.$request->ip().'|'.$request->route('ulid')),
            ];
        });

        RateLimiter::for('ads-impression', function (Request $request) {
            return [
                Limit::perMinute(120)->by('ip:'.$request->ip()),
                Limit::perMinute(10)->by('ad:'.$request->ip().'|'.$request->route('ulid')),
            ];
        });

        RateLimiter::for('ads-admin-write', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?? $request->ip());
        });

        RateLimiter::for('ads-admin-upload', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?? $request->ip());
        });
    }
}
