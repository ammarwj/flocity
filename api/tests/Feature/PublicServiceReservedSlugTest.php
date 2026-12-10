<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slug `darurat` bentrok permanen dengan segmen STATIS web
 * `/layanan/darurat` (ditemukan audit `qa` 2026-12-10). Nama layanan
 * "Darurat" itu SAH sebagai data — yang dicadangkan hanya slug
 * telanjangnya, lewat `PublicServiceSlugService::RESERVED_SLUGS`.
 * Layanan bernama "Darurat" tetap diterima (bukan ditolak dengan
 * error) dan mendapat slug ber-sufiks (`darurat-2`, dst), dan slug
 * itu tetap bisa dibuka lewat endpoint publik.
 */
class PublicServiceReservedSlugTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithManagePermission(): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin-'.uniqid()]);
        $permission = Permission::firstOrCreate(
            ['slug' => 'public_services.manage'],
            ['scope' => 'platform', 'description' => 'Mengelola layanan publik']
        );

        DB::table('role_permissions')->insert([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function category(): PublicServiceCategory
    {
        return PublicServiceCategory::create([
            'slug' => 'kategori-'.uniqid(),
            'name' => 'Kategori Probe',
            'sort_order' => 0,
        ]);
    }

    public function test_service_named_darurat_gets_a_suffixed_slug_not_the_reserved_bare_one_and_stays_reachable(): void
    {
        $admin = $this->adminWithManagePermission();
        $category = $this->category();

        $response = $this->actingAs($admin)
            ->postJson('/api/admin/public-services', [
                'category' => $category->slug,
                'name' => 'Darurat',
                'phone' => '0800000000',
                'source' => 'Dinas Terkait',
            ])
            ->assertCreated();

        $slug = $response->json('data.slug');

        $this->assertNotSame('darurat', $slug);
        $this->assertStringStartsWith('darurat-', $slug);

        $service = PublicService::where('slug', $slug)->first();
        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        $this->getJson("/api/public-services/{$slug}")
            ->assertOk()
            ->assertJson(['data' => ['slug' => $slug, 'name' => 'Darurat']]);
    }
}
