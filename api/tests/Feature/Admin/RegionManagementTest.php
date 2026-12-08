<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformRole;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `PUT /api/admin/regions/{level}/{code}` — ubah nama, TANPA kemampuan
 * hapus. Dibuktikan: tidak ada route DELETE yang terdaftar untuk ini.
 */
class RegionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_regions_manage_can_rename_province_by_code(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'regions.manage',
            'scope' => 'platform',
            'description' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        $province = Province::create(['code' => '99', 'name' => 'Nama Lama']);

        $this->actingAs($admin)
            ->putJson("/api/admin/regions/provinces/{$province->code}", ['name' => 'Nama Baru'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru');

        $this->assertSame('Nama Baru', $province->fresh()->name);
    }

    public function test_admin_without_regions_manage_is_denied(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $province = Province::create(['code' => '98', 'name' => 'X']);

        $this->actingAs($admin)
            ->putJson("/api/admin/regions/provinces/{$province->code}", ['name' => 'Y'])
            ->assertForbidden();
    }

    public function test_no_delete_route_exists_for_regions(): void
    {
        $this->assertFalse(
            Route::has('admin.regions.destroy')
        );

        $hasDeleteRegionsRoute = collect(Route::getRoutes())
            ->contains(fn ($route) => $route->methods() === ['DELETE'] && str_contains($route->uri(), 'admin/regions'));

        $this->assertFalse($hasDeleteRegionsRoute, 'Tidak boleh ada route DELETE untuk wilayah.');
    }
}
