<?php

namespace Tests\Feature;

use App\Models\PlatformRole;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Tahap 1 — `plans.view`/`plans.manage` baru di PermissionSeeder.
 * Belum ada endpoint (Tahap 3 nanti), jadi ini mengikat di level
 * seeder/resolver: izin tidak jatuh ke role yang salah. Gate HTTP-nya
 * sendiri diuji ulang saat controller plan mendarat.
 *
 * Pasangan pembanding: admin platform (lantai sempit) vs super admin
 * (seluruh permission) vs akun tanpa role platform sama sekali.
 */
class PlanPermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new RoleSeeder)->run();
        (new PermissionSeeder)->run();
    }

    public function test_admin_has_plans_view_but_not_plans_manage(): void
    {
        $adminRole = PlatformRole::where('slug', 'admin')->firstOrFail();
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        $this->assertTrue($admin->hasPlatformPermission('plans.view'));
        $this->assertFalse($admin->hasPlatformPermission('plans.manage'));
    }

    public function test_super_admin_has_both_plans_view_and_plans_manage(): void
    {
        $superAdminRole = PlatformRole::where('slug', 'super_admin')->firstOrFail();
        $superAdmin = User::factory()->create(['platform_role_id' => $superAdminRole->id]);

        $this->assertTrue($superAdmin->hasPlatformPermission('plans.view'));
        $this->assertTrue($superAdmin->hasPlatformPermission('plans.manage'));
    }

    public function test_account_without_platform_role_has_neither_permission(): void
    {
        $plainUser = User::factory()->create(['platform_role_id' => null]);

        $this->assertFalse($plainUser->hasPlatformPermission('plans.view'));
        $this->assertFalse($plainUser->hasPlatformPermission('plans.manage'));
    }
}
