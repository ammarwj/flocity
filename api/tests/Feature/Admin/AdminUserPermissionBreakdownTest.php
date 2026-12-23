<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `GET /api/admin/users/{ulid}/permissions`: dialog izin di
 * /admin/pengguna membaca status dari sini, bukan dari daftar di web.
 *
 * Pasangan pembanding (CLAUDE.md "test membandingkan"):
 *  - dua admin ber-role IDENTIK, satu diberi grant dan satu tidak: hasil
 *    `effective` wajib berbeda. Test satu admin akan hijau walau tabel
 *    override tidak pernah dibaca.
 *  - deny pada permission yang role-nya izinkan: `from_role` true tetapi
 *    `effective` false.
 *  - daftar mengikuti tabel `permissions`: permission baru muncul tanpa
 *    perubahan web.
 */
class AdminUserPermissionBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->super = User::factory()->create(['platform_role_id' => $this->roleId('super_admin')]);
    }

    public function test_two_admins_with_identical_role_differ_only_by_override(): void
    {
        $plain = $this->makeAdmin();
        $granted = $this->makeAdmin();
        $this->override($granted, 'categories.manage', 'grant');

        $plainRow = $this->row($plain, 'categories.manage');
        $grantedRow = $this->row($granted, 'categories.manage');

        $this->assertFalse($plainRow['from_role']);
        $this->assertNull($plainRow['override']);
        $this->assertFalse($plainRow['effective']);

        $this->assertFalse($grantedRow['from_role']);
        $this->assertSame('grant', $grantedRow['override']);
        $this->assertTrue($grantedRow['effective']);
    }

    public function test_deny_beats_role_floor(): void
    {
        $denied = $this->makeAdmin();
        $this->override($denied, 'users.view', 'deny');

        $deniedRow = $this->row($denied, 'users.view');
        $plainRow = $this->row($this->makeAdmin(), 'users.view');

        $this->assertTrue($plainRow['from_role']);
        $this->assertTrue($plainRow['effective']);

        $this->assertTrue($deniedRow['from_role']);
        $this->assertSame('deny', $deniedRow['override']);
        $this->assertFalse($deniedRow['effective']);
    }

    /**
     * `effective` harus SAMA dengan gate sungguhan, bukan hanya dengan
     * angka yang endpoint ini hitung: admin yang dilaporkan punya
     * `categories.manage` benar-benar bisa membuka endpoint kategori, yang
     * tidak dilaporkan benar-benar ditolak.
     */
    public function test_effective_flag_matches_the_real_gate(): void
    {
        $granted = $this->makeAdmin();
        $this->override($granted, 'categories.manage', 'grant');
        $plain = $this->makeAdmin();

        $payload = ['name' => 'Kategori Uji', 'slug' => 'kategori-uji'];

        $this->assertTrue($this->row($granted, 'categories.manage')['effective']);
        $this->actingAs($granted)->postJson('/api/admin/categories', $payload)
            ->assertSuccessful();

        $this->assertFalse($this->row($plain, 'categories.manage')['effective']);
        $this->actingAs($plain)->postJson('/api/admin/categories', ['name' => 'Kategori Dua', 'slug' => 'kategori-dua'])
            ->assertForbidden();
    }

    public function test_list_comes_from_permissions_table_including_new_rows(): void
    {
        $admin = $this->makeAdmin();

        $slugs = collect($this->list($admin)->json('data'))->pluck('slug');

        // Tujuh permission yang hilang dari daftar tulis-tangan web lama.
        foreach (['plans.view', 'plans.manage', 'payments.view', 'ads.manage', 'ads.publish', 'faqs.manage', 'discount_codes.manage', 'users.create'] as $slug) {
            $this->assertContains($slug, $slugs);
        }

        // Tidak ada permission sumbu entitas yang menyusup.
        $this->assertTrue($slugs->every(fn (string $slug) => ! str_starts_with($slug, 'entity.')));

        Permission::create(['slug' => 'percobaan.baru', 'scope' => 'platform', 'description' => 'Izin baru']);
        $this->assertContains('percobaan.baru', collect($this->list($admin)->json('data'))->pluck('slug'));
    }

    public function test_meta_can_manage_follows_override_service_rules(): void
    {
        $admin = $this->makeAdmin();
        $otherSuper = User::factory()->create(['platform_role_id' => $this->roleId('super_admin')]);
        $citizen = User::factory()->create(['platform_role_id' => null]);

        $this->list($admin)->assertJsonPath('meta.can_manage', true)->assertJsonPath('meta.reason', null);
        $this->list($otherSuper)->assertJsonPath('meta.can_manage', false);
        $this->list($citizen)->assertJsonPath('meta.can_manage', false);

        // Pembanding aktor: admin dengan users.view boleh MEMBACA daftar
        // izin admin lain, tetapi meta-nya bilang ia tidak bisa mengubah.
        $viewer = $this->makeAdmin();
        $this->actingAs($viewer)
            ->getJson("/api/admin/users/{$admin->ulid}/permissions")
            ->assertOk()
            ->assertJsonPath('meta.can_manage', false)
            ->assertJsonPath('meta.reason', 'Hanya Super Admin yang dapat mengatur izin admin platform.');
    }

    public function test_row_flag_can_manage_permissions_in_user_list(): void
    {
        $admin = $this->makeAdmin();
        $citizen = User::factory()->create(['platform_role_id' => null]);

        $rows = collect($this->actingAs($this->super)->getJson('/api/admin/users')->assertOk()->json('data'))->keyBy('id');

        $this->assertTrue($rows[$admin->ulid]['can_manage_permissions']);
        $this->assertFalse($rows[$citizen->ulid]['can_manage_permissions']);
        $this->assertFalse($rows[$this->super->ulid]['can_manage_permissions']);

        // Pembanding aktor: baris admin yang sama, dilihat admin lain.
        $viewerRows = collect($this->actingAs($this->makeAdmin())->getJson('/api/admin/users')->json('data'))->keyBy('id');
        $this->assertFalse($viewerRows[$admin->ulid]['can_manage_permissions']);
    }

    public function test_non_delegable_permission_is_flagged_and_refused_by_writer(): void
    {
        $admin = $this->makeAdmin();

        $this->assertFalse($this->row($admin, 'users.platform_role.manage')['delegable']);
        $this->assertTrue($this->row($admin, 'users.create')['delegable']);

        $this->actingAs($this->super)
            ->putJson("/api/admin/users/{$admin->ulid}/permissions", ['permission' => 'users.platform_role.manage', 'effect' => 'grant'])
            ->assertStatus(422);
        $this->assertDatabaseMissing('user_platform_permissions', ['user_id' => $admin->id]);

        // Pembanding: permission biasa lolos lewat endpoint yang sama.
        $this->actingAs($this->super)
            ->putJson("/api/admin/users/{$admin->ulid}/permissions", ['permission' => 'users.create', 'effect' => 'grant'])
            ->assertOk();
        $this->assertTrue($this->row($admin, 'users.create')['effective']);
    }

    public function test_entity_manager_cannot_read_permission_breakdown(): void
    {
        $owner = User::factory()->create(['platform_role_id' => null]);
        $admin = $this->makeAdmin();

        $this->actingAs($owner)
            ->getJson("/api/admin/users/{$admin->ulid}/permissions")
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');
    }

    public function test_grant_then_clear_round_trip_through_endpoints(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($this->super)
            ->putJson("/api/admin/users/{$admin->ulid}/permissions", ['permission' => 'faqs.manage', 'effect' => 'grant'])
            ->assertOk();
        $this->assertSame('grant', $this->row($admin, 'faqs.manage')['override']);

        $this->actingAs($this->super)
            ->putJson("/api/admin/users/{$admin->ulid}/permissions", ['permission' => 'faqs.manage', 'effect' => 'deny'])
            ->assertOk();
        $this->assertSame('deny', $this->row($admin, 'faqs.manage')['override']);
        $this->assertSame(1, DB::table('user_platform_permissions')->where('user_id', $admin->id)->count());

        $this->actingAs($this->super)
            ->deleteJson("/api/admin/users/{$admin->ulid}/permissions", ['permission' => 'faqs.manage'])
            ->assertOk();
        $row = $this->row($admin, 'faqs.manage');
        $this->assertNull($row['override']);
        $this->assertFalse($row['effective']);
    }

    private function makeAdmin(): User
    {
        return User::factory()->create(['platform_role_id' => $this->roleId('admin')]);
    }

    private function list(User $target)
    {
        return $this->actingAs($this->super)
            ->getJson("/api/admin/users/{$target->ulid}/permissions")
            ->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $target, string $slug): array
    {
        $row = collect($this->list($target)->json('data'))->firstWhere('slug', $slug);
        $this->assertNotNull($row, "Permission {$slug} tidak ada di daftar.");

        return $row;
    }

    private function roleId(string $slug): int
    {
        return PlatformRole::where('slug', $slug)->value('id');
    }

    private function override(User $user, string $slug, string $effect): void
    {
        DB::table('user_platform_permissions')->insert([
            'user_id' => $user->id,
            'permission_id' => Permission::where('slug', $slug)->value('id'),
            'effect' => $effect,
            'granted_by' => $this->super->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
