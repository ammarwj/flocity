<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pasangan (c) CLAUDE.md "Model data & kepemilikan" — pengelola entitas
 * vs admin platform pada gate admin platform (PublicServicePolicy).
 * Pengelola ENTITAS ditolak, admin PLATFORM diizinkan.
 *
 * Test ini SENGAJA masih memakai `entity_roles.slug = 'admin'`, walau
 * keputusan user 2026-12-08 mengganti nama role entitas jadi `operator`
 * supaya tidak tertukar arti. Alasannya: yang diuji di sini adalah bahwa
 * pemisahan sumbu tidak bergantung pada nama. Kalau suatu hari ada yang
 * membuat role entitas bernama "admin" lagi — lewat UI, seeder lain, atau
 * data lama — ia tetap harus ditolak di gate platform. Mengganti slug
 * test ini ke `operator` justru menghapus pembandingnya.
 */
class PlatformVsEntityRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_entity_admin_is_denied_platform_admin_gate_but_platform_admin_is_allowed(): void
    {
        $service = PublicService::create([
            'category_id' => PublicServiceCategory::create([
                'slug' => 'kesehatan',
                'name' => 'Kesehatan',
                'sort_order' => 0,
            ])->id,
            'name' => 'Ambulans Kota',
            'slug' => 'ambulans-kota-'.uniqid(),
            'phone' => '119',
        ]);

        // --- Admin ENTITAS: role entity_roles.slug = 'admin', TANPA platform_role_id.
        $entityAdminRole = EntityRole::factory()->create(['slug' => 'admin']);
        $entityAdminPermission = Permission::create([
            'slug' => 'entity.profile.manage',
            'scope' => 'entity',
            'description' => 'Mengubah profil entitas',
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $entityAdminRole->id,
            'role_scope' => 'entity',
            'permission_id' => $entityAdminPermission->id,
            'created_at' => now(),
        ]);

        $entityAdminUser = User::factory()->create(['platform_role_id' => null]);
        EntityMember::create([
            'entity_id' => Entity::factory()->create()->id,
            'user_id' => $entityAdminUser->id,
            'entity_role_id' => $entityAdminRole->id,
            'accepted_at' => now(),
        ]);

        $this->assertFalse($entityAdminUser->can('update', $service));

        // --- Admin PLATFORM: role platform_roles.slug = 'admin', punya platform_role_id.
        $platformAdminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $platformPermission = Permission::create([
            'slug' => 'public_services.manage',
            'scope' => 'platform',
            'description' => 'Mengelola layanan publik',
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $platformAdminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $platformPermission->id,
            'created_at' => now(),
        ]);

        $platformAdminUser = User::factory()->create(['platform_role_id' => $platformAdminRole->id]);

        $this->assertTrue($platformAdminUser->can('update', $service));
    }
}
