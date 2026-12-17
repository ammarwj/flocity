<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use App\Support\PermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 4 Tahap 1 (docs/phase4-progress.md §0.3) — sembilan permission
 * baru belum punya Policy/Controller (Tahap 2+), jadi pembandingnya
 * lewat `PermissionResolver` langsung, sama seperti gate yang nanti
 * dipakai tiap tahap. Pola pembanding sama dengan
 * `EntityRoleAuthorizationTest`: dua anggota ber-role IDENTIK, satu
 * diberi izin satu tidak; lalu satu `deny` walau role-nya mengizinkan.
 * Test satu anggota akan hijau walau tabel override tidak pernah dibaca.
 */
class EntityNewPermissionGrantDenyTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );
    }

    private function grantToRole(EntityRole $role, string $slug): void
    {
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->permission($slug)->id,
            'created_at' => now(),
        ]);
    }

    private function override(EntityMember $member, string $slug, string $effect): void
    {
        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $member->id,
            'permission_id' => $this->permission($slug)->id,
            'effect' => $effect,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function member(Entity $entity, EntityRole $role): EntityMember
    {
        return EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => User::factory()->create()->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function newPermissionProvider(): array
    {
        return [
            'entity.catalog.manage' => ['entity.catalog.manage'],
            'entity.articles.manage' => ['entity.articles.manage'],
            'entity.articles.publish' => ['entity.articles.publish'],
            'entity.forms.manage' => ['entity.forms.manage'],
            'entity.forms.submissions.view' => ['entity.forms.submissions.view'],
            // `entity.forms.submissions.delete` sengaja tidak ada lagi
            // (Tahap 5, §0.0f) — lihat FormSubmissionDeleteOwnerOnlyTest.
            'entity.analytics.view' => ['entity.analytics.view'],
        ];
    }

    /**
     * Dua anggota `operator` ber-role IDENTIK, keduanya TANPA grant dari
     * role (lantai operator tetap hanya `entity.qrcode.view`). Satu
     * diberi izin per-anggota, satu tidak — hasilnya wajib beda.
     */
    #[DataProvider('newPermissionProvider')]
    public function test_member_granted_permission_differs_from_identical_role_member_without_it(string $slug): void
    {
        $entity = Entity::factory()->create();
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        // operatorRole TIDAK diberi slug ini dari role — lantainya sempit.

        $granted = $this->member($entity, $operatorRole);
        $plain = $this->member($entity, $operatorRole);

        $this->override($granted, $slug, 'grant');

        $this->assertTrue(PermissionResolver::entityMember($granted, $slug));
        $this->assertFalse(PermissionResolver::entityMember($plain, $slug));
    }

    /**
     * `deny` per-anggota mengalahkan grant dari role — dua anggota
     * ber-role SAMA yang role-nya mengizinkan, satu di-`deny`.
     */
    #[DataProvider('newPermissionProvider')]
    public function test_deny_overrides_role_grant_for_new_permission(string $slug): void
    {
        $entity = Entity::factory()->create();
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $this->grantToRole($ownerRole, $slug);

        $denied = $this->member($entity, $ownerRole);
        $allowed = $this->member($entity, $ownerRole);

        $this->override($denied, $slug, 'deny');

        $this->assertFalse(PermissionResolver::entityMember($denied, $slug));
        $this->assertTrue(PermissionResolver::entityMember($allowed, $slug));
    }

    /**
     * Platform: `ads.manage`/`ads.publish` sama-sama diberikan per
     * anggota, bukan lewat role `admin`. Dua admin platform ber-role
     * IDENTIK, satu diberi `ads.manage` satu tidak.
     */
    public function test_platform_admin_granted_ads_permission_differs_from_identical_admin_without_it(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $adsPermission = Permission::firstOrCreate(
            ['slug' => 'ads.manage'],
            ['scope' => 'platform', 'description' => 'ads.manage']
        );

        $granted = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $plain = User::factory()->create(['platform_role_id' => $adminRole->id]);

        DB::table('user_platform_permissions')->insert([
            'user_id' => $granted->id,
            'permission_id' => $adsPermission->id,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(PermissionResolver::platform($granted, 'ads.manage'));
        $this->assertFalse(PermissionResolver::platform($plain, 'ads.manage'));
    }
}
