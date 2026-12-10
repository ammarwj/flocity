<?php

namespace Tests\Feature;

use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * `bootstrap/app.php` tidak pernah memanggil `trustProxies` (ditemukan
 * audit `qa` 2026-12-10). Tanpa itu, `$request->ip()` di belakang
 * nginx production SELALU membalas IP nginx, bukan IP pengunjung
 * sungguhan — rate limit per-IP (`throttle:3,10` laporan warga, dkk)
 * jadi EFEKTIF GLOBAL: satu pengunjung kena limit, SEMUA pengunjung
 * lain lewat proxy yang sama ikut terblokir.
 *
 * Test MEMBANDINGKAN dua konfigurasi proxy, bukan hanya satu sisi:
 * - proxy DIPERCAYA → dua klien dengan `X-Forwarded-For` berbeda
 *   mendapat bucket rate-limit TERPISAH, walau `REMOTE_ADDR` (alamat
 *   proxy) sama persis.
 * - proxy TIDAK dipercaya → dua klien yang sama tetap berbagi SATU
 *   bucket (header `X-Forwarded-For` diabaikan), karena `ip()` jatuh
 *   ke `REMOTE_ADDR` yang sama untuk semua.
 *
 * Konfigurasi proxy diubah langsung lewat `TrustProxies::flushState()`
 * + `Config::set('trustedproxy.proxies', ...)` — ini persis jalur yang
 * dibaca middleware saat `TrustProxies::at()` belum dipanggil
 * (lihat `Illuminate\Http\Middleware\TrustProxies::setTrustedProxyIpAddresses()`,
 * yang jatuh ke `config('trustedproxy.proxies')` saat properti statis
 * kosong) — bukan jalur tiruan, jalur asli yang sama dipakai production.
 */
class TrustedProxyRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        Config::set('trustedproxy.proxies', '*');

        parent::tearDown();
    }

    private function publishedService(): PublicService
    {
        $category = PublicServiceCategory::create([
            'slug' => 'kat-'.uniqid(),
            'name' => 'Kategori '.uniqid(),
            'sort_order' => 0,
        ]);

        $service = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Layanan '.uniqid(),
            'slug' => 'layanan-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ]);

        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        return $service->fresh();
    }

    private function reportPayload(): array
    {
        return [
            'issue_type' => 'nomor_tidak_aktif',
            'message' => 'Nomor ini sudah tidak bisa dihubungi.',
            'reporter_name' => 'Warga',
            'reporter_contact' => '0811000000',
        ];
    }

    public function test_different_forwarded_for_ips_get_separate_rate_limit_buckets_when_proxy_is_trusted(): void
    {
        TrustProxies::flushState();
        Config::set('trustedproxy.proxies', '10.0.0.1');

        $service = $this->publishedService();

        $clientOne = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.50',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
                ->assertCreated();
        }

        $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertStatus(429);

        // Pembanding: klien KEDUA lewat proxy YANG SAMA (`REMOTE_ADDR`
        // identik), tapi `X-Forwarded-For` berbeda — proxy dipercaya,
        // jadi bucket-nya TERPISAH dan permintaan ini LOLOS walau
        // klien pertama sudah kena 429.
        $clientTwo = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.60',
        ]);

        $clientTwo->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertCreated();
    }

    public function test_different_forwarded_for_ips_share_one_rate_limit_bucket_when_proxy_is_not_trusted(): void
    {
        TrustProxies::flushState();
        Config::set('trustedproxy.proxies', []);

        $service = $this->publishedService();

        $clientOne = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.50',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
                ->assertCreated();
        }

        $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertStatus(429);

        // SAMA `REMOTE_ADDR` (proxy tidak dipercaya, header
        // `X-Forwarded-For` diabaikan) walau `X-Forwarded-For` berbeda
        // dari klien pertama — ini PERSIS bug yang ditemukan audit:
        // pengunjung lain di belakang proxy yang sama ikut terblokir.
        $clientTwo = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.99',
        ]);

        $clientTwo->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertStatus(429);
    }

    /**
     * Pembanding yang TIDAK memanggil `Config::set` sama sekali — ini
     * menembak jalur wiring SUNGGUHAN: `config/trustedproxy.php`
     * membaca `TRUSTED_PROXIES` dari env (default `*` kalau env
     * kosong), dan `TrustProxies` middleware jatuh ke config itu
     * karena `bootstrap/app.php` SENGAJA tidak memanggil
     * `TrustProxies::at()`. Tanpa test ini, dua test di atas bisa
     * hijau selamanya walau `config/trustedproxy.php` dikosongkan
     * total (`'proxies' => null`) — keduanya meniru hasil akhir lewat
     * `Config::set` langsung, tidak pernah membuktikan berkas config
     * itu sendiri benar menyalakannya.
     */
    /**
     * Membaca jalur env→config SUNGGUHAN — tanpa `Config::set` — dan
     * memaku DEFAULT-nya, bukan perilakunya.
     *
     * Audit `security` 2026-12-10: default lama `'*'` terbukti
     * meloloskan brute force login tanpa batas (`X-Forwarded-For`
     * diputar → `401 ×12` alih-alih 429) dan `201 ×15` di endpoint
     * laporan yang batasnya 3. Defaultnya sekarang KOSONG: proxy tidak
     * dipercaya kecuali disebut eksplisit.
     *
     * Kenapa kosong lebih aman daripada `'*'`, dan kenapa test ini ada:
     * gejala "tidak percaya siapa pun" adalah rate limit yang terasa
     * global — terlihat jelas, tidak merusak keamanan. Gejala `'*'`
     * tidak terlihat sama sekali dan merusak keamanan. Default yang
     * salah arah harus yang gagal berisik.
     *
     * Sabotase yang HARUS memerahkan test ini: mengabaikan env di
     * `config/trustedproxy.php` lalu mengembalikan `'*'` — sabotase itu
     * sebelumnya lolos dengan 351 test tetap hijau, karena nol test
     * membaca jalur env-nya.
     */
    public function test_real_env_backed_config_defaults_to_trusting_no_proxy(): void
    {
        TrustProxies::flushState();

        $proxies = config('trustedproxy.proxies');

        $this->assertNotSame(
            '*',
            $proxies,
            'config/trustedproxy.php mempercayai SEMUA proxy secara default — itu persis temuan yang ditutup audit security 2026-12-10.'
        );

        $this->assertSame(
            [],
            $proxies,
            'Default TRUSTED_PROXIES harus daftar kosong (fail-loud), bukan nilai lain.'
        );

        // Perilakunya mengikuti default itu: `X-Forwarded-For` diabaikan,
        // jadi dua header berbeda dari satu REMOTE_ADDR tetap SATU bucket.
        // Inilah yang membuat pemalsuan header tidak bisa melewati limit.
        $service = $this->publishedService();

        $clientOne = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.70',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
                ->assertCreated();
        }

        $clientOne->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertStatus(429);

        // Header DIGANTI, REMOTE_ADDR sama → tetap 429. Kalau ini 201,
        // berarti proxy dipercaya walau tidak disebut, dan rate limit
        // bisa dilewati dengan satu header.
        $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.80',
        ])->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertStatus(429);
    }
}
