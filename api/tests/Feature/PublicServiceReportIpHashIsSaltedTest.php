<?php

namespace Tests\Feature;

use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\PublicServiceReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `PublicServiceReportController::ipHash()` memakai `hash('sha256', $ip)`
 * polos (ditemukan audit `qa` 2026-12-10) — SHA-256 tanpa garam dari
 * input sekecil alamat IP dapat dibalik lewat tabel pelangi atas
 * seluruh ruang alamat yang realistis. Diganti `hash_hmac('sha256',
 * $ip, config('app.key'))`.
 *
 * Test MEMBANDINGKAN tiga hal, bukan satu: IP berbeda → hash berbeda,
 * IP sama → hash konsisten, DAN hasilnya BUKAN `hash('sha256', $ip)`
 * polos — baris ketiga ini yang membuktikan HMAC benar dipakai,
 * bukan hanya "ada hash apa saja".
 */
class PublicServiceReportIpHashIsSaltedTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_ip_hash_differs_by_ip_is_consistent_for_the_same_ip_and_is_not_plain_sha256(): void
    {
        $service = $this->publishedService();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertCreated();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertCreated();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.22'])
            ->postJson("/api/public-services/{$service->slug}/reports", $this->reportPayload())
            ->assertCreated();

        $hashes = PublicServiceReport::where('public_service_id', $service->id)
            ->orderBy('id')
            ->pluck('ip_hash')
            ->all();

        [$first, $second, $third] = $hashes;

        // IP sama → hash konsisten.
        $this->assertSame($first, $second);

        // IP berbeda → hash berbeda.
        $this->assertNotSame($first, $third);

        // BUKAN SHA-256 polos tanpa garam — ini yang membuktikan HMAC
        // benar dipakai, bukan hanya "ada hash apa saja".
        $this->assertNotSame(hash('sha256', '203.0.113.11'), $first);
        $this->assertNotSame(hash('sha256', '203.0.113.22'), $third);

        // Sama persis dengan HMAC yang dihasilkan kunci aplikasi —
        // membuktikan garamnya adalah `config('app.key')`, bukan
        // nilai lain yang kebetulan tidak polos.
        $this->assertSame(hash_hmac('sha256', '203.0.113.11', (string) config('app.key')), $first);
    }
}
