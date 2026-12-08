<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `PUT/DELETE /api/admin/users/{ulid}/permissions` lewat HTTP nyata.
 * Controller TIDAK menulis guard sendiri — ia menangkap exception dari
 * `PermissionOverrideService` dan mengubahnya jadi response. Di sini
 * dibuktikan bentuk responsnya (403 untuk UnauthorizedException), bukan
 * cuma unit test service-nya (sudah ada di PlatformPermissionOverrideTest).
 */
class UserPermissionOverrideEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_grant_permission_via_endpoint_but_super_admin_can(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);

        DB::table('permissions')->insert([
            'slug' => 'categories.manage',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $target = User::factory()->create(['platform_role_id' => $adminRole->id]);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->ulid}/permissions", [
                'permission' => 'categories.manage',
                'effect' => 'grant',
            ])
            ->assertForbidden();

        $this->actingAs($super)
            ->putJson("/api/admin/users/{$target->ulid}/permissions", [
                'permission' => 'categories.manage',
                'effect' => 'grant',
            ])
            ->assertOk();

        $this->assertDatabaseHas('user_platform_permissions', [
            'user_id' => $target->id,
            'effect' => 'grant',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $super->id,
            'action' => 'permission.platform.grant',
            'subject_id' => $target->id,
        ]);
    }

    public function test_clear_permission_via_endpoint_removes_override_and_logs_actor(): void
    {
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);

        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'categories.manage',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $target = User::factory()->create(['platform_role_id' => $adminRole->id]);

        DB::table('user_platform_permissions')->insert([
            'user_id' => $target->id,
            'permission_id' => $permissionId,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($super)
            ->deleteJson("/api/admin/users/{$target->ulid}/permissions", ['permission' => 'categories.manage'])
            ->assertOk();

        $this->assertDatabaseMissing('user_platform_permissions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $super->id,
            'action' => 'permission.platform.clear',
        ]);
    }
}
