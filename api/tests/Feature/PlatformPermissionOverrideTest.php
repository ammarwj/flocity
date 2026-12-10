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
use App\Services\PermissionOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\UnauthorizedException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-08: role platform dipangkas jadi `super_admin`
 * dan `admin`; "admin konten" dan "admin verifikasi" adalah role `admin`
 * yang SAMA dengan izin per-anggota berbeda.
 *
 * Yang diuji di sini bukan "izin tersimpan", tapi empat batas yang kalau
 * jebol berarti eskalasi wewenang:
 *   1. grant per-anggota memberi wewenang yang role tidak punya
 *   2. deny per-anggota mengalahkan role
 *   3. hanya super admin yang boleh memberi izin
 *   4. permission entitas tidak bisa nyangkut ke sumbu platform
 */
class PlatformPermissionOverrideTest extends TestCase
{
    use RefreshDatabase;

    private function service(): PublicService
    {
        return PublicService::create([
            'category_id' => PublicServiceCategory::create([
                'slug' => 'kesehatan-'.uniqid(),
                'name' => 'Kesehatan',
                'sort_order' => 0,
            ])->id,
            'name' => 'Ambulans Kota',
            'slug' => 'ambulans-kota-'.uniqid(),
            'phone' => '119',
        ]);
    }

    private function permission(string $slug, string $scope = 'platform'): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => $scope, 'description' => $slug]
        );
    }

    private function grantToRole(PlatformRole $role, string $slug): void
    {
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $this->permission($slug)->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Dua admin, role IDENTIK, hasil beda. Inilah yang menggantikan role
     * `content_operator`: admin yang diberi `public_services.manage`.
     * Kalau resolver mengabaikan tabel override, assert pertama merah.
     */
    public function test_grant_per_member_gives_permission_role_does_not_have(): void
    {
        $service = $this->service();
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);

        // Role `admin` TIDAK punya public_services.manage — lantai sempit.
        $this->grantToRole($superRole, 'public_services.manage');

        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $contentAdmin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $plainAdmin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $super, $contentAdmin, 'public_services.manage', 'grant', 'admin konten'
        );

        $this->assertTrue($contentAdmin->fresh()->can('update', $service));
        $this->assertFalse($plainAdmin->fresh()->can('update', $service));
    }

    /**
     * `deny` mengalahkan role. Pembandingnya admin dengan role sama tanpa
     * deny — keduanya dapat permission dari role yang identik.
     */
    public function test_deny_per_member_overrides_permission_granted_by_role(): void
    {
        $service = $this->service();
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);

        $this->grantToRole($adminRole, 'public_services.manage');

        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $denied = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $allowed = User::factory()->create(['platform_role_id' => $adminRole->id]);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $super, $denied, 'public_services.manage', 'deny', 'dicabut sementara'
        );

        $this->assertFalse($denied->fresh()->can('update', $service));
        $this->assertTrue($allowed->fresh()->can('update', $service));
    }

    /**
     * Eskalasi wewenang: admin tidak boleh memberi izin, termasuk ke
     * dirinya sendiri. Pembandingnya super admin pada pemanggilan yang
     * sama persis — kalau guard-nya tidak ada, keduanya lolos.
     */
    public function test_only_super_admin_can_grant_platform_permission(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);

        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);
        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $target = User::factory()->create(['platform_role_id' => $adminRole->id]);

        $this->permission('public_services.manage');
        $service = app(PermissionOverrideService::class);

        // Admin memberi izin ke DIRINYA SENDIRI — wajib ditolak.
        try {
            $service->setPlatformPermission($admin, $admin, 'public_services.manage', 'grant');
            $this->fail('Admin platform berhasil memberi izin ke dirinya sendiri.');
        } catch (UnauthorizedException) {
            $this->assertTrue(true);
        }

        // Super admin pada pemanggilan yang sama bentuknya — wajib lolos.
        $row = $service->setPlatformPermission($super, $target, 'public_services.manage', 'grant');
        $this->assertSame('grant', $row->effect);
        $this->assertSame($super->id, $row->granted_by, 'Aktor wajib tercatat (§11.2).');
    }

    /**
     * Super admin tidak bisa dilucuti lewat deny. Satu baris deny ke super
     * admin terakhir mengunci platform tanpa jalan kembali.
     */
    public function test_super_admin_cannot_be_stripped_by_deny(): void
    {
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $actor = User::factory()->create(['platform_role_id' => $superRole->id]);
        $other = User::factory()->create(['platform_role_id' => $superRole->id]);

        $this->permission('public_services.manage');

        $this->expectException(InvalidArgumentException::class);
        app(PermissionOverrideService::class)
            ->setPlatformPermission($actor, $other, 'public_services.manage', 'deny');
    }

    /**
     * Kebocoran antar-sumbu. Permission ber-scope 'entity' tidak boleh
     * dipakai di sumbu platform — CLAUDE.md "dua sumbu terpisah".
     * Pembandingnya slug platform yang sah pada pemanggilan sama.
     */
    public function test_entity_scoped_permission_cannot_be_granted_on_platform_axis(): void
    {
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);

        $super = User::factory()->create(['platform_role_id' => $superRole->id]);
        $target = User::factory()->create(['platform_role_id' => $adminRole->id]);

        $this->permission('entity.gallery.manage', 'entity');
        $this->permission('public_services.manage', 'platform');

        $service = app(PermissionOverrideService::class);

        try {
            $service->setPlatformPermission($super, $target, 'entity.gallery.manage', 'grant');
            $this->fail('Permission ber-scope entity lolos ke sumbu platform.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $row = $service->setPlatformPermission($super, $target, 'public_services.manage', 'grant');
        $this->assertSame('grant', $row->effect);
    }

    /**
     * Override menambah wewenang DI DALAM sumbu, bukan memasukkan orang ke
     * dalamnya. User tanpa `platform_role_id` tetap bukan staf platform
     * walau diberi permission platform langsung di database.
     */
    public function test_grant_does_not_turn_non_staff_into_platform_staff(): void
    {
        $service = $this->service();
        $outsider = User::factory()->create(['platform_role_id' => null]);

        // Lewati service, tulis langsung — menguji resolver, bukan guard.
        DB::table('user_platform_permissions')->insert([
            'user_id' => $outsider->id,
            'permission_id' => $this->permission('public_services.manage')->id,
            'effect' => 'grant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($outsider->fresh()->can('update', $service));
    }

    /**
     * Owner entitas saja yang mengatur izin pengelola, dan owner DI
     * ENTITAS ITU. Owner entitas lain wajib ditolak — kalau tidak, siapa
     * pun yang punya satu entitas bisa mengatur izin di entitas orang
     * lain.
     */
    public function test_only_owner_of_that_entity_can_grant_entity_permission(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);

        $entityA = Entity::factory()->create();
        $entityB = Entity::factory()->create();

        $ownerA = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entityA->id, 'user_id' => $ownerA->id,
            'entity_role_id' => $ownerRole->id, 'accepted_at' => now(),
        ]);

        $ownerB = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entityB->id, 'user_id' => $ownerB->id,
            'entity_role_id' => $ownerRole->id, 'accepted_at' => now(),
        ]);

        $targetInA = EntityMember::create([
            'entity_id' => $entityA->id, 'user_id' => User::factory()->create()->id,
            'entity_role_id' => $operatorRole->id, 'accepted_at' => now(),
        ]);

        $this->permission('entity.gallery.manage', 'entity');
        $service = app(PermissionOverrideService::class);

        // Owner entitas B mengatur izin di entitas A — wajib ditolak.
        try {
            $service->setEntityPermission($ownerB, $targetInA, 'entity.gallery.manage', 'grant');
            $this->fail('Owner entitas lain berhasil mengatur izin di entitas A.');
        } catch (UnauthorizedException) {
            $this->assertTrue(true);
        }

        // Owner entitas A pada pemanggilan sama bentuknya — wajib lolos.
        $row = $service->setEntityPermission($ownerA, $targetInA, 'entity.gallery.manage', 'grant');
        $this->assertSame('grant', $row->effect);
        $this->assertSame($ownerA->id, $row->granted_by);
    }
}
