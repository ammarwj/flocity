<?php

namespace Tests\Feature;

use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit independen Phase 3 (bukan laporan `backend`) — gap yang belum
 * punya test: `?q=` dengan payload aneh selain `'` di kedua endpoint
 * (regresi sanitizer bersama `TsQuery`), `deleted_at` tidak boleh
 * bocor ke response publik, layanan soft-delete tidak boleh muncul di
 * FTS/akses langsung, admin tanpa token 401 bukan 403, dan kategori
 * publik membawa `is_emergency` tanpa `id` numerik.
 */
class PublicServiceLeakAndInjectionProbeTest extends TestCase
{
    use RefreshDatabase;

    private function category(): PublicServiceCategory
    {
        return PublicServiceCategory::create(['slug' => 'kat-'.uniqid(), 'name' => 'Kat', 'sort_order' => 0]);
    }

    private function publishedService(array $attributes = []): PublicService
    {
        $service = PublicService::create(array_merge([
            'category_id' => $this->category()->id,
            'name' => 'Layanan '.uniqid(),
            'slug' => 'layanan-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas',
        ], $attributes));
        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        return $service->fresh();
    }

    public function test_weird_q_payloads_never_500_on_either_endpoint(): void
    {
        $this->publishedService();

        $payloads = ['&', '|', '!', ':*', '"', '""', "''", str_repeat('a', 10000), '<->', "'; DROP TABLE public_services; --"];

        foreach ($payloads as $payload) {
            $r1 = $this->getJson('/api/public-services?q='.rawurlencode($payload));
            $this->assertNotEquals(500, $r1->getStatusCode(), "public-services crashed on payload: {$payload} -> ".$r1->getStatusCode().' '.$r1->getContent());

            $r2 = $this->getJson('/api/directory?q='.rawurlencode($payload));
            $this->assertNotEquals(500, $r2->getStatusCode(), "directory crashed on payload: {$payload} -> ".$r2->getStatusCode());
        }
    }

    public function test_deleted_at_never_leaks_in_public_responses(): void
    {
        $service = $this->publishedService();

        $index = $this->getJson('/api/public-services')->assertOk();
        $this->assertArrayNotHasKey('deleted_at', $index->json('data.0'));

        $show = $this->getJson('/api/public-services/'.$service->ulid)->assertOk();
        $this->assertArrayNotHasKey('deleted_at', $show->json());
    }

    public function test_soft_deleted_service_does_not_leak_via_fts_or_direct_access(): void
    {
        $service = $this->publishedService(['name' => 'Puskesmas Terhapus Unik']);
        $service->delete();

        $search = $this->getJson('/api/public-services?q=Puskesmas Terhapus Unik')->assertOk();
        $this->assertCount(0, $search->json('data'));

        $this->getJson('/api/public-services/'.$service->ulid)->assertNotFound();
        $this->getJson('/api/public-services/'.$service->slug)->assertNotFound();
    }

    public function test_admin_endpoint_without_token_is_401_not_403(): void
    {
        $this->getJson('/api/admin/public-services')->assertStatus(401);
    }

    public function test_categories_endpoint_exposes_is_emergency_but_no_internal_id(): void
    {
        $this->category();
        $emergency = PublicServiceCategory::create(['slug' => 'darurat-'.uniqid(), 'name' => 'Darurat', 'sort_order' => 1, 'is_emergency' => true]);

        $response = $this->getJson('/api/public-services/categories')->assertOk();
        $byslug = collect($response->json('data') ?? $response->json())->keyBy('slug');

        $this->assertTrue((bool) $byslug[$emergency->slug]['is_emergency']);
        $this->assertArrayNotHasKey('id', $byslug[$emergency->slug]);
    }
}
