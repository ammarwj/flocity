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
 * `PublicServicePolicy::view()` mensyaratkan `public_services.manage`
 * SAJA (ditemukan audit `qa` 2026-12-10) — admin `publish`-only
 * (verification officer) dapat 403 sekadar MEMBUKA halaman detail
 * dashboard, walau endpoint `publish` miliknya sendiri berfungsi.
 * Diperbaiki: `view()` jadi `manage` ATAU `publish`. `update()`/
 * `destroy()` TETAP hanya `manage` — admin `publish`-only tidak boleh
 * mengubah data, hanya menerbitkan.
 *
 * Empat sel, bukan satu sisi:
 * - admin `publish`-only: show 200, update 403.
 * - admin `manage`-only: show 200, publish 403.
 *
 * Plus flag turunan baru `can_manage` di `Admin\PublicServiceResource`
 * (pola sama dengan `can_publish`) — diuji dari kedua sisi juga.
 */
class PublicServiceAdminViewPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function platformUser(array $permissionSlugs): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin-'.uniqid()]);

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['scope' => 'platform', 'description' => $slug]
            );

            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'role_scope' => 'platform',
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return User::factory()->create(['platform_role_id' => $role->id]);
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

    public function test_publish_only_admin_can_show_but_not_update(): void
    {
        $service = $this->publishedService();
        $publishOnly = $this->platformUser(['public_services.publish']);

        $this->actingAs($publishOnly)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk();

        $this->actingAs($publishOnly)
            ->putJson("/api/admin/public-services/{$service->ulid}", [
                'name' => 'Nama Diubah',
                'category' => $service->category->slug ?? null,
                'phone' => '0899999999',
            ])
            ->assertStatus(403);
    }

    public function test_manage_only_admin_can_show_but_not_publish(): void
    {
        $service = $this->publishedService();
        $manageOnly = $this->platformUser(['public_services.manage']);

        $this->actingAs($manageOnly)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk();

        $this->actingAs($manageOnly)
            ->postJson("/api/admin/public-services/{$service->ulid}/publish")
            ->assertStatus(403);
    }

    public function test_resource_can_manage_and_can_publish_flags_match_actors_permissions(): void
    {
        $service = $this->publishedService();

        $publishOnly = $this->platformUser(['public_services.publish']);
        $responseA = $this->actingAs($publishOnly)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk();

        $responseA->assertJson([
            'data' => [
                'can_manage' => false,
                'can_publish' => true,
            ],
        ]);

        $manageOnly = $this->platformUser(['public_services.manage']);
        $responseB = $this->actingAs($manageOnly)
            ->getJson("/api/admin/public-services/{$service->ulid}")
            ->assertOk();

        $responseB->assertJson([
            'data' => [
                'can_manage' => true,
                'can_publish' => false,
            ],
        ]);
    }
}
