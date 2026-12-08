<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `PUT /api/admin/users/{ulid}/platform-role` — privilese Super Admin
 * MURNI. Admin yang diberi `users.platform_role.manage` lewat override
 * TETAP ditolak; super admin pada pemanggilan sama bentuknya lolos.
 * Ini pasangan yang membuktikan guard di UserPolicy::managePlatformRole
 * bukan cuma permission check.
 */
class UserPlatformRoleGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_even_with_permission_override_is_denied_but_super_admin_succeeds(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);

        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'users.platform_role.manage',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Super admin butuh permission ini lewat ROLE-nya juga —
        // `managePlatformRole` memeriksa `hasPlatformRole('super_admin')
        // && hasPlatformPermission(...)`, dua syarat, bukan satu.
        DB::table('role_permissions')->insert([
            'role_id' => $superRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);

        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $target = User::factory()->create(['platform_role_id' => null]);

        // Beri admin override permission users.platform_role.manage secara
        // langsung (bukan lewat service — menguji gate, bukan service).
        DB::table('user_platform_permissions')->insert([
            'user_id' => $admin->id,
            'permission_id' => DB::table('permissions')->where('slug', 'users.platform_role.manage')->value('id'),
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->ulid}/platform-role", ['platform_role' => 'admin'])
            ->assertForbidden();

        $this->assertNull($target->fresh()->platform_role_id);

        $this->actingAs($super)
            ->putJson("/api/admin/users/{$target->ulid}/platform-role", ['platform_role' => 'admin'])
            ->assertOk();

        $this->assertSame($adminRole->id, $target->fresh()->platform_role_id);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $super->id,
            'action' => 'user.platform_role.changed',
            'subject_id' => $target->id,
        ]);
    }

    public function test_suspend_user_status_is_recorded_in_audit_log_with_actor(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        DB::table('role_permissions')->insert([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => DB::table('permissions')->insertGetId([
                'slug' => 'users.manage',
                'scope' => 'platform',
                'description' => 'x',
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'created_at' => now(),
        ]);

        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $target = User::factory()->create(['status' => 'active']);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->ulid}/status", ['status' => 'suspended'])
            ->assertOk();

        $this->assertSame('suspended', $target->fresh()->status);

        $log = AuditLog::where('action', 'user.status.changed')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame($target->id, $log->subject_id);
    }
}
