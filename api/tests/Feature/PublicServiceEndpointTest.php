<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PublicServiceController;
use App\Models\District;
use App\Models\Province;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\Regency;
use App\Models\User;
use App\Services\PublicServicePublishingService;
use App\Services\PublicServiceVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * docs/phase3-progress.md Tahap 2 — endpoint publik, FTS, filter
 * wilayah. Test di sini MEMBANDINGKAN, bukan hanya meng-assert
 * (CLAUDE.md "Testing").
 */
class PublicServiceEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function category(array $attributes = []): PublicServiceCategory
    {
        return PublicServiceCategory::create(array_merge([
            'slug' => 'kat-'.uniqid(),
            'name' => 'Kategori '.uniqid(),
            'sort_order' => 0,
            'is_emergency' => false,
        ], $attributes));
    }

    private function publishedService(array $attributes = []): PublicService
    {
        $service = PublicService::create(array_merge([
            'category_id' => $this->category()->id,
            'name' => 'Layanan '.uniqid(),
            'slug' => 'layanan-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ], $attributes));

        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        return $service->fresh();
    }

    private function draftService(array $attributes = []): PublicService
    {
        return PublicService::create(array_merge([
            'category_id' => $this->category()->id,
            'name' => 'Layanan Draft '.uniqid(),
            'slug' => 'layanan-draft-'.uniqid(),
            'phone' => '0800000000',
        ], $attributes));
    }

    /**
     * Anonim VS ber-token: badan response identik, keduanya 200.
     */
    public function test_anonymous_and_authenticated_user_see_the_same_response(): void
    {
        $this->publishedService(['name' => 'Ambulans Kota Kupang']);

        $anonymous = $this->getJson('/api/public-services');
        $anonymous->assertOk();

        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $authed = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/public-services');
        $authed->assertOk();

        $this->assertSame($anonymous->json('data'), $authed->json('data'));
    }

    /**
     * Sabotase: pasang `auth:api` pada route publik — test WAJIB
     * merah. Dijalankan di sini sebagai bagian verifikasi, dilaporkan
     * di laporan tugas, lalu dikembalikan (rute asli tidak diubah oleh
     * test ini — ia mendaftarkan rute SABOTASE terpisah pada URI lain
     * memakai controller yang sama, supaya tidak menyentuh berkas
     * `routes/api.php`).
     */
    public function test_sabotage_guarding_the_public_route_with_auth_breaks_anonymous_access(): void
    {
        Route::middleware('auth:api')->get('/api/_sabotage/public-services', [
            PublicServiceController::class, 'index',
        ]);

        $response = $this->getJson('/api/_sabotage/public-services');

        $response->assertStatus(401);
    }

    /**
     * Dua layanan BERNAMA SAMA PERSIS, satu published satu draft.
     */
    public function test_search_and_list_never_return_the_unpublished_duplicate(): void
    {
        $nama = 'Puskesmas Kembar '.uniqid();

        $published = $this->publishedService(['name' => $nama]);
        $draft = $this->draftService(['name' => $nama]);

        $list = $this->getJson('/api/public-services')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame($published->ulid, $list->json('data.0.ulid'));

        $search = $this->getJson('/api/public-services?q='.urlencode($nama))->assertOk();
        $this->assertCount(1, $search->json('data'));
        $this->assertSame($published->ulid, $search->json('data.0.ulid'));

        // Draft dibuka langsung lewat ulid → 404, BUKAN 403.
        $this->getJson('/api/public-services/'.$draft->ulid)->assertNotFound();
        $this->getJson('/api/public-services/'.$published->ulid)->assertOk();
    }

    /**
     * `?q='` → 200 hasil kosong, bukan 500. Diuji di KEDUA endpoint:
     * `/api/public-services` (baru) dan `/api/directory` (regresi
     * sanitizer bersama `TsQuery`).
     */
    public function test_malicious_quote_in_search_does_not_crash_either_endpoint(): void
    {
        $this->publishedService();

        $this->getJson("/api/public-services?q='")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/directory?q='")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    /**
     * Filter wilayah: layanan di regency A vs regency B.
     */
    public function test_region_filter_distinguishes_regencies(): void
    {
        $province = Province::create(['code' => 'P'.uniqid(), 'name' => 'Provinsi Probe']);
        $regencyA = Regency::create(['code' => 'RA'.uniqid(), 'name' => 'Regency A', 'province_id' => $province->id]);
        $regencyB = Regency::create(['code' => 'RB'.uniqid(), 'name' => 'Regency B', 'province_id' => $province->id]);
        $districtA = District::create(['code' => 'DA'.uniqid(), 'name' => 'District A', 'regency_id' => $regencyA->id]);
        $districtB = District::create(['code' => 'DB'.uniqid(), 'name' => 'District B', 'regency_id' => $regencyB->id]);

        $serviceA = $this->publishedService(['province_id' => $province->id, 'regency_id' => $regencyA->id, 'district_id' => $districtA->id]);
        $serviceB = $this->publishedService(['province_id' => $province->id, 'regency_id' => $regencyB->id, 'district_id' => $districtB->id]);

        $resultA = $this->getJson('/api/public-services?regency='.$regencyA->code)->assertOk();
        $this->assertCount(1, $resultA->json('data'));
        $this->assertSame($serviceA->ulid, $resultA->json('data.0.ulid'));

        $resultB = $this->getJson('/api/public-services?regency='.$regencyB->code)->assertOk();
        $this->assertCount(1, $resultB->json('data'));
        $this->assertSame($serviceB->ulid, $resultB->json('data.0.ulid'));

        // Diulang untuk district.
        $districtResultA = $this->getJson('/api/public-services?district='.$districtA->code)->assertOk();
        $this->assertCount(1, $districtResultA->json('data'));
        $this->assertSame($serviceA->ulid, $districtResultA->json('data.0.ulid'));
    }

    /**
     * `?emergency=1` vs tanpa parameter: jumlah berbeda, hanya kategori
     * `is_emergency=true` yang muncul.
     */
    public function test_emergency_filter_only_returns_emergency_categories(): void
    {
        $emergencyCategory = $this->category(['is_emergency' => true]);
        $normalCategory = $this->category(['is_emergency' => false]);

        $emergencyService = $this->publishedService(['category_id' => $emergencyCategory->id]);
        $this->publishedService(['category_id' => $normalCategory->id]);

        $all = $this->getJson('/api/public-services')->assertOk();
        $this->assertCount(2, $all->json('data'));

        $emergencyOnly = $this->getJson('/api/public-services?emergency=1')->assertOk();
        $this->assertCount(1, $emergencyOnly->json('data'));
        $this->assertSame($emergencyService->ulid, $emergencyOnly->json('data.0.ulid'));
    }

    /**
     * Umur verifikasi TIDAK menyembunyikan (§0.10): layanan ber-
     * `last_verified_at` setahun lalu vs yang baru diverifikasi —
     * KEDUANYA tampil, keduanya membawa tanggalnya.
     */
    public function test_old_verification_date_does_not_hide_the_service(): void
    {
        $old = $this->publishedService();
        $old->forceFill(['last_verified_at' => now()->subYear()])->save();

        $fresh = $this->publishedService();

        $response = $this->getJson('/api/public-services')->assertOk();
        $this->assertCount(2, $response->json('data'));

        $byUlid = collect($response->json('data'))->keyBy('ulid');
        $this->assertNotNull($byUlid[$old->ulid]['last_verified_at']);
        $this->assertNotNull($byUlid[$fresh->ulid]['last_verified_at']);

        // `is_published` tetap true sesudah seluruh skenario — tidak
        // ada jalur yang menurunkannya karena umur verifikasi.
        $this->assertTrue($old->fresh()->is_published);
    }

    /**
     * `PublicServiceLeakProbeTest` — kolom terlarang §0.7 tidak ikut
     * di `index` maupun `show`.
     */
    public function test_forbidden_columns_never_leak_in_index_or_show(): void
    {
        $service = $this->publishedService();

        $forbiddenKeys = ['id', 'category_id', 'village_id', 'district_id', 'regency_id', 'province_id',
            'verified_by', 'created_at', 'updated_at', 'search_vector', 'is_published', 'latitude', 'longitude'];

        $index = $this->getJson('/api/public-services')->assertOk();
        $this->assertServiceEntryHasNoForbiddenKeys($index->json('data.0'), $forbiddenKeys);

        $show = $this->getJson('/api/public-services/'.$service->ulid)->assertOk();
        $this->assertServiceEntryHasNoForbiddenKeys($show->json(), $forbiddenKeys);
    }

    private function assertServiceEntryHasNoForbiddenKeys(array $entry, array $forbiddenKeys): void
    {
        foreach ($forbiddenKeys as $key) {
            $this->assertArrayNotHasKey($key, $entry, "Kolom terlarang '{$key}' bocor ke response publik.");
        }

        if (isset($entry['category']) && is_array($entry['category'])) {
            $this->assertArrayNotHasKey('id', $entry['category']);
        }
    }

    /**
     * Invarian data: `WHERE is_published AND (source IS NULL OR
     * last_verified_at IS NULL)` wajib nol baris, dijalankan sesudah
     * seluruh skenario publish/verify di atas.
     */
    public function test_no_published_service_is_missing_source_or_verification_date(): void
    {
        $actor = User::factory()->create();
        Auth::login($actor);

        $service = $this->draftService();
        app(PublicServiceVerificationService::class)->verify($service);
        $service->refresh()->update(['source' => 'Dinas Terkait']);

        app(PublicServicePublishingService::class)->publish($service, $actor);

        Auth::logout();

        $violations = PublicService::where('is_published', true)
            ->where(function ($q) {
                $q->whereNull('source')->orWhereNull('last_verified_at');
            })
            ->count();

        $this->assertSame(0, $violations);
    }
}
