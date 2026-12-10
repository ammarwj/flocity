<?php

namespace Tests\Feature;

use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Services\PublicServiceSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit independen Phase 3 — gap yang belum punya test: slug yang
 * diarsipkan (`public_service_slugs`) milik layanan yang KEMUDIAN
 * di-soft-delete tidak boleh jadi jalan masuk membaca layanan yang
 * sudah dihapus. `PublicServiceController::show()` fallback ke
 * `PublicServiceSlug::with('publicService')` — relasi itu memakai
 * global scope `SoftDeletes` secara default, jadi `publicService`
 * HARUS null untuk layanan yang sudah dihapus. Test ini membuktikan
 * itu, bukan menduganya dari baca kode.
 */
class PublicServiceArchivedSlugOfDeletedServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_archived_slug_of_a_later_soft_deleted_service_returns_404(): void
    {
        $category = PublicServiceCategory::create(['slug' => 'kat-'.uniqid(), 'name' => 'Kat', 'sort_order' => 0]);

        $service = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Layanan Arsip Lalu Hapus',
            'slug' => 'layanan-arsip-lalu-hapus-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ]);
        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        $oldSlug = $service->slug;

        app(PublicServiceSlugService::class)->archive($service);
        $service->slug = 'layanan-arsip-lalu-hapus-baru-'.uniqid();
        $service->save();

        // Slug baru masih bisa dibuka SEBELUM dihapus — pembanding.
        $this->getJson('/api/public-services/'.$service->slug)->assertOk();

        $service->delete();

        $this->getJson('/api/public-services/'.$service->slug)->assertNotFound();
        $this->getJson('/api/public-services/'.$oldSlug)->assertNotFound();
    }
}
