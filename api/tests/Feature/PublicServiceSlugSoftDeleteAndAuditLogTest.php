<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Perbaikan atas dua temuan audit `qa` independen (laporan tugas
 * perbaikan Phase 3):
 *
 * 1. `PublicServiceSlugService::isTaken()` lolos slug milik layanan
 *    yang sudah SOFT-DELETE karena global scope `SoftDeletes`
 *    menyembunyikannya dari query — padahal `public_services.slug`
 *    adalah `UNIQUE` polos di database, bukan partial index. Tanpa
 *    `withTrashed()`, nama yang menabrak slug layanan terhapus
 *    membalas 500 (`SQLSTATE[23505]`) bukan slug ber-suffix.
 * 2. Tidak ada audit log beraktor untuk create/update/delete layanan
 *    publik — hanya publish/unpublish/verify yang tercatat sebelumnya.
 */
class PublicServiceSlugSoftDeleteAndAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $permissionSlugs = ['public_services.manage']): User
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

    private function category(): PublicServiceCategory
    {
        return PublicServiceCategory::create([
            'slug' => 'kat-'.uniqid(),
            'name' => 'Kategori '.uniqid(),
            'sort_order' => 0,
            'is_emergency' => false,
        ]);
    }

    // -----------------------------------------------------------------
    // Slug soft-delete — MEMBANDINGKAN nama yang menabrak slug
    // soft-deleted (harus ber-suffix, bukan 500) dengan nama yang
    // benar-benar unik (harus TANPA suffix).
    // -----------------------------------------------------------------

    public function test_name_colliding_with_a_soft_deleted_services_slug_gets_a_suffixed_slug_not_a_500(): void
    {
        $admin = $this->admin();
        $category = $this->category();

        $deleted = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Puskesmas Sejahtera',
            'slug' => 'puskesmas-sejahtera',
            'phone' => '0800000001',
        ]);
        $deleted->delete();

        $this->assertNotNull($deleted->fresh()->deleted_at);

        // Pembanding: nama yang benar-benar unik -> slug TANPA suffix.
        $uniqueResponse = $this->actingAs($admin)->postJson('/api/admin/public-services', [
            'name' => 'Layanan Benar-Benar Unik '.uniqid(),
            'category' => $category->slug,
            'phone' => '0800000002',
        ])->assertCreated();

        $this->assertStringNotContainsString(
            '-2',
            $uniqueResponse->json('data.slug')
        );

        // Subjek: nama yang menabrak slug SOFT-DELETED -> 201 dengan
        // slug ber-suffix, BUKAN 500.
        $collisionResponse = $this->actingAs($admin)->postJson('/api/admin/public-services', [
            'name' => 'Puskesmas Sejahtera',
            'category' => $category->slug,
            'phone' => '0800000003',
        ])->assertCreated();

        $this->assertSame('puskesmas-sejahtera-2', $collisionResponse->json('data.slug'));

        // Jalur update() juga harus aman dari tabrakan yang sama.
        $other = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Layanan Lain '.uniqid(),
            'slug' => 'layanan-lain-'.uniqid(),
            'phone' => '0800000004',
        ]);

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$other->ulid}", [
            'name' => 'Puskesmas Sejahtera',
            'category' => $category->slug,
            'phone' => '0800000005',
        ])->assertOk()
            ->assertJsonPath('data.slug', 'puskesmas-sejahtera-3');
    }

    // -----------------------------------------------------------------
    // Audit log beraktor untuk create/update/delete.
    // -----------------------------------------------------------------

    public function test_create_update_delete_public_service_all_record_an_audit_log_with_the_actor(): void
    {
        $admin = $this->admin();
        $category = $this->category();

        $created = $this->actingAs($admin)->postJson('/api/admin/public-services', [
            'name' => 'Layanan Audit',
            'category' => $category->slug,
            'phone' => '0800000008',
        ])->assertCreated();

        $ulid = $created->json('data.ulid');
        $service = PublicService::where('ulid', $ulid)->firstOrFail();

        $createdLog = AuditLog::where('action', 'public_service.created')
            ->where('subject_id', $service->id)
            ->firstOrFail();
        $this->assertNotNull($createdLog->actor_id);
        $this->assertSame($admin->id, $createdLog->actor_id);

        $this->actingAs($admin)->putJson("/api/admin/public-services/{$ulid}", [
            'name' => 'Layanan Audit Diubah',
            'category' => $category->slug,
            'phone' => '0800000009',
        ])->assertOk();

        $updatedLog = AuditLog::where('action', 'public_service.updated')
            ->where('subject_id', $service->id)
            ->firstOrFail();
        $this->assertNotNull($updatedLog->actor_id);
        $this->assertSame($admin->id, $updatedLog->actor_id);

        $this->actingAs($admin)->deleteJson("/api/admin/public-services/{$ulid}")->assertNoContent();

        $deletedLog = AuditLog::where('action', 'public_service.deleted')
            ->where('subject_id', $service->id)
            ->firstOrFail();
        $this->assertNotNull($deletedLog->actor_id);
        $this->assertSame($admin->id, $deletedLog->actor_id);
    }
}
