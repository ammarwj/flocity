<?php

namespace Tests\Feature\Admin;

use App\Models\District;
use App\Models\PlatformRole;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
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

    private function regionAdmin(): User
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

        return User::factory()->create(['platform_role_id' => $adminRole->id]);
    }

    /**
     * Dua provinsi lengkap sampai desa, supaya setiap filter induk punya
     * pembanding dari provinsi lain.
     *
     * @return array<string, Province|Regency|District|Village>
     */
    private function twoProvinces(): array
    {
        $a = Province::create(['code' => '91', 'name' => 'Provinsi Alfa']);
        $b = Province::create(['code' => '92', 'name' => 'Provinsi Beta']);
        $ra = Regency::create(['code' => '9101', 'name' => 'Kabupaten Alfa', 'province_id' => $a->id]);
        $rb = Regency::create(['code' => '9201', 'name' => 'Kabupaten Beta', 'province_id' => $b->id]);
        $da = District::create(['code' => '910101', 'name' => 'Kecamatan Alfa', 'regency_id' => $ra->id]);
        $db = District::create(['code' => '920101', 'name' => 'Kecamatan Beta', 'regency_id' => $rb->id]);
        $va = Village::create(['code' => '9101012001', 'name' => 'Sukamaju', 'district_id' => $da->id]);
        $vb = Village::create(['code' => '9201012001', 'name' => 'Sukamaju', 'district_id' => $db->id]);

        return compact('a', 'b', 'ra', 'rb', 'da', 'db', 'va', 'vb');
    }

    public function test_list_is_gated_by_regions_manage_and_platform_staff(): void
    {
        Province::create(['code' => '91', 'name' => 'Provinsi Alfa']);

        $this->actingAs($this->regionAdmin())
            ->getJson('/api/admin/regions/provinces')
            ->assertOk()
            ->assertJsonPath('data.0.code', '91');

        $plainAdmin = User::factory()->create([
            'platform_role_id' => PlatformRole::factory()->create(['slug' => 'admin-tanpa-izin'])->id,
        ]);
        $this->actingAs($plainAdmin)
            ->getJson('/api/admin/regions/provinces')
            ->assertForbidden()
            ->assertJsonPath('message', 'Tidak berhak mengelola data wilayah.');

        // Bukan staf platform: ditolak gerbang pertama, dibuktikan lewat PESANNYA.
        $owner = User::factory()->create(['platform_role_id' => null]);
        $this->actingAs($owner)
            ->getJson('/api/admin/regions/provinces')
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');
    }

    public function test_village_list_carries_parent_chain_so_twin_names_are_distinguishable(): void
    {
        $this->twoProvinces();

        $rows = $this->actingAs($this->regionAdmin())
            ->getJson('/api/admin/regions/villages')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->json('data');

        $this->assertSame(['Sukamaju', 'Sukamaju'], array_column($rows, 'name'));
        $this->assertSame('Kecamatan Alfa', $rows[0]['district']['name']);
        $this->assertSame('Kabupaten Alfa', $rows[0]['regency']['name']);
        $this->assertSame('Provinsi Alfa', $rows[0]['province']['name']);
        $this->assertSame('Provinsi Beta', $rows[1]['province']['name']);
    }

    public function test_parent_filter_keeps_only_children_of_that_parent(): void
    {
        $this->twoProvinces();
        $admin = $this->regionAdmin();

        foreach (['province' => '91', 'regency' => '9101', 'district' => '910101'] as $param => $code) {
            $this->actingAs($admin)
                ->getJson("/api/admin/regions/villages?{$param}={$code}")
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.code', '9101012001')
                ->assertJsonPath("filters.{$param}.code", $code);

            $other = ['province' => '92', 'regency' => '9201', 'district' => '920101'][$param];
            $this->actingAs($admin)
                ->getJson("/api/admin/regions/villages?{$param}={$other}")
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.code', '9201012001');
        }

        $this->actingAs($admin)
            ->getJson('/api/admin/regions/regencies?province=92')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kabupaten Beta')
            ->assertJsonPath('filters.province.name', 'Provinsi Beta');
    }

    public function test_unknown_parent_code_is_404_not_an_empty_list(): void
    {
        $this->twoProvinces();

        $this->actingAs($this->regionAdmin())
            ->getJson('/api/admin/regions/villages?regency=0000')
            ->assertNotFound();
    }

    public function test_search_matches_name_or_code_prefix_and_escapes_wildcards(): void
    {
        $this->twoProvinces();
        $admin = $this->regionAdmin();

        $this->actingAs($admin)
            ->getJson('/api/admin/regions/districts?q=beta')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kecamatan Beta');

        $this->actingAs($admin)
            ->getJson('/api/admin/regions/districts?q=9101')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '910101');

        // `%` adalah karakter biasa, bukan "cocokkan semua".
        $this->actingAs($admin)
            ->getJson('/api/admin/regions/districts?q=%25')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Bentuk array diabaikan (QueryParam), bukan 500.
        $this->actingAs($admin)
            ->getJson('/api/admin/regions/districts?q[]=x')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_list_is_paginated(): void
    {
        $province = Province::create(['code' => '91', 'name' => 'Provinsi Alfa']);
        for ($i = 1; $i <= 26; $i++) {
            Regency::create([
                'code' => sprintf('91%02d', $i),
                'name' => "Kabupaten {$i}",
                'province_id' => $province->id,
            ]);
        }
        $admin = $this->regionAdmin();

        $this->actingAs($admin)
            ->getJson('/api/admin/regions/regencies')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 26)
            ->assertJsonPath('meta.last_page', 2);

        $this->actingAs($admin)
            ->getJson('/api/admin/regions/regencies?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '9126');
    }

    public function test_unknown_level_is_not_routed(): void
    {
        $this->actingAs($this->regionAdmin())
            ->getJson('/api/admin/regions/users')
            ->assertNotFound();
    }
}
