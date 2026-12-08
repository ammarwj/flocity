<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CRUD kategori admin. `id` BIGINT tidak pernah di response — hanya
 * `slug`. Pembanding: admin tanpa `categories.manage` ditolak, admin
 * dengan permission itu lolos, endpoint SAMA.
 */
class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithCategoriesManage(): User
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'categories.manage',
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

    public function test_admin_without_permission_is_denied_but_admin_with_permission_can_create_category(): void
    {
        // Role TERPISAH dari manager: izin diberikan per ROLE di helper
        // ini (role_permissions), jadi admin lantai sempit butuh role
        // platform-nya sendiri supaya tidak ikut mewarisi permission itu.
        $plainAdminRole = PlatformRole::factory()->create(['slug' => 'admin-lantai-sempit']);
        $plainAdmin = User::factory()->create(['platform_role_id' => $plainAdminRole->id]);
        $manager = $this->adminWithCategoriesManage();

        $this->actingAs($plainAdmin)
            ->postJson('/api/admin/categories', ['slug' => 'kuliner', 'name' => 'Kuliner'])
            ->assertForbidden();

        $response = $this->actingAs($manager)
            ->postJson('/api/admin/categories', ['slug' => 'kuliner', 'name' => 'Kuliner'])
            ->assertCreated();

        $response->assertJsonMissingPath('data.id');
        $this->assertSame('kuliner', $response->json('data.slug'));
    }

    public function test_category_id_bigint_never_appears_in_response(): void
    {
        $manager = $this->adminWithCategoriesManage();
        Category::create(['slug' => 'jasa', 'name' => 'Jasa', 'sort_order' => 0]);

        $response = $this->actingAs($manager)->getJson('/api/admin/categories')->assertOk();

        $response->assertJsonMissingPath('data.0.id');
    }

    public function test_updating_category_by_slug_changes_parent_via_parent_slug(): void
    {
        $manager = $this->adminWithCategoriesManage();
        $parent = Category::create(['slug' => 'bisnis', 'name' => 'Bisnis', 'sort_order' => 0]);
        $child = Category::create(['slug' => 'umkm', 'name' => 'UMKM', 'sort_order' => 1]);

        $this->actingAs($manager)
            ->putJson("/api/admin/categories/{$child->slug}", ['parent' => 'bisnis'])
            ->assertOk()
            ->assertJsonPath('data.parent', 'bisnis');

        $this->assertSame($parent->id, $child->fresh()->parent_id);
    }
}
