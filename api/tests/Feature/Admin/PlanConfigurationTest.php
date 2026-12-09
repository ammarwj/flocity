<?php

namespace Tests\Feature\Admin;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 2 Tahap 3 (docs/phase2-progress.md) — admin CRUD paket, fitur,
 * dan batas "tanpa deploy". Pasangan pembanding wajib, bukan assert
 * satu subjek (.claude/agents/qa.md, CLAUDE.md "Testing").
 */
class PlanConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function galleryFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
    }

    private function adminWithPlansManage(): User
    {
        $super = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);

        Permission::firstOrCreate(
            ['slug' => 'plans.manage'],
            ['scope' => 'platform', 'description' => 'Mengubah paket, harga, fitur, dan batas']
        );
        Permission::firstOrCreate(
            ['slug' => 'plans.view'],
            ['scope' => 'platform', 'description' => 'Melihat daftar paket, fitur, dan batas']
        );

        $superUser = User::factory()->create(['platform_role_id' => $super->id]);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $superUser, $admin, 'plans.manage', 'grant'
        );
        app(PermissionOverrideService::class)->setPlatformPermission(
            $superUser, $admin, 'plans.view', 'grant'
        );

        return $admin;
    }

    private function adminWithoutPlansManage(): User
    {
        $adminRole = PlatformRole::query()->where('slug', 'admin')->first()
            ?? PlatformRole::factory()->create(['slug' => 'admin']);

        return User::factory()->create(['platform_role_id' => $adminRole->id]);
    }

    private function entityOwner(): User
    {
        $role = EntityRole::factory()->create(['slug' => 'owner']);
        $user = User::factory()->create(['platform_role_id' => null]);

        EntityMember::create([
            'entity_id' => Entity::factory()->create()->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    /**
     * Pasangan 1 — admin DENGAN `plans.manage` vs admin TANPA izin
     * itu, endpoint yang sama → 200 vs 403.
     */
    public function test_admin_with_plans_manage_can_store_plan_but_admin_without_it_is_forbidden(): void
    {
        $withPermission = $this->adminWithPlansManage();
        $withoutPermission = $this->adminWithoutPlansManage();

        $payload = [
            'slug' => 'starter',
            'name' => 'Starter',
            'price_monthly' => 15000,
        ];

        $this->actingAs($withoutPermission)
            ->postJson('/api/admin/plans', $payload + ['slug' => 'starter-denied'])
            ->assertForbidden();

        $this->actingAs($withPermission)
            ->postJson('/api/admin/plans', $payload)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'starter');
    }

    /**
     * Pasangan 2 — admin platform vs OWNER ENTITAS di endpoint admin
     * paket → 403 keduanya, tapi alasannya beda: owner berhenti di
     * `platform.staff`. Assert PESAN middleware-nya (CLAUDE.md —
     * `EnsurePlatformStaff` bisa dikosongkan total dan test yang hanya
     * assert status 403 tetap hijau).
     */
    public function test_entity_owner_is_rejected_by_platform_staff_middleware_message_not_just_status(): void
    {
        $owner = $this->entityOwner();

        $this->actingAs($owner)
            ->getJson('/api/admin/plans')
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');

        $admin = $this->adminWithoutPlansManage();

        // Pembanding: admin platform TANPA plans.manage juga 403, tapi
        // dengan pesan Policy generik — BUKAN pesan middleware, karena
        // ia sudah lolos `platform.staff` (dia memang staf platform).
        $this->actingAs($admin)
            ->postJson('/api/admin/plans', ['slug' => 'x', 'name' => 'X', 'price_monthly' => 1000])
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak berhak melakukan tindakan ini.');
    }

    /**
     * Pasangan 3 — PALING PENTING: "tanpa deploy". Ubah
     * `plan_features.value` lewat `PUT .../features`, lalu panggil
     * `GET /api/entities/{ulid}` sebagai owner yang berlangganan paket
     * itu, assert `gallery_limit` SUDAH BERUBAH di request berikutnya
     * TANPA restart, TANPA `config:clear`.
     */
    public function test_updating_plan_feature_value_changes_gallery_limit_on_next_request_without_deploy(): void
    {
        $admin = $this->adminWithPlansManage();

        $plan = Plan::factory()->create(['is_default' => false]);
        $plan->features()->attach($this->galleryFeature()->id, ['value' => 10, 'enabled' => true]);

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();
        $entity = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        // Baseline SEBELUM admin mengubah apa pun.
        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.gallery_limit', 10);

        // Admin mengubah batas lewat endpoint — BUKAN seeder, BUKAN
        // config, BUKAN restart.
        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'gallery_max_photos', 'value' => 42],
                ],
            ])
            ->assertOk();

        // Request BERIKUTNYA, tanpa apa pun di antaranya selain PUT di
        // atas, sudah melihat angka baru.
        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.gallery_limit', 42);
    }

    /**
     * Pasangan 4 — buat paket BARU lewat endpoint admin (bukan
     * seeder), langganankan entitas ke paket itu, assert batasnya
     * berlaku di `GET /api/entities/{ulid}`.
     */
    public function test_newly_created_plan_via_admin_endpoint_enforces_its_limit_for_subscribed_entity(): void
    {
        $admin = $this->adminWithPlansManage();
        $this->galleryFeature();

        $storeResponse = $this->actingAs($admin)
            ->postJson('/api/admin/plans', [
                'slug' => 'brand-new-plan',
                'name' => 'Paket Baru',
                'price_monthly' => 77000,
            ])
            ->assertCreated();

        $planUlid = $storeResponse->json('data.id');

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$planUlid}/features", [
                'features' => [
                    ['key' => 'gallery_max_photos', 'value' => 17],
                ],
            ])
            ->assertOk();

        $plan = Plan::where('ulid', $planUlid)->firstOrFail();

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();
        $entity = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.gallery_limit', 17);
    }

    /**
     * Pasangan 5 — menonaktifkan paket (`is_active = false`) adalah
     * aksi pemasaran, bukan pencabutan layanan: hilang dari query
     * `active()`, TAPI entitas yang sedang berlangganan padanya TIDAK
     * kehilangan fiturnya lewat `GET /api/entities/{ulid}`.
     *
     * Belum ada endpoint publik daftar paket di Phase 1/2 (dicatat di
     * laporan) — pasangan "hilang dari daftar publik" diuji lewat
     * scope `Plan::active()` langsung, pasangan "tetap dapat fitur"
     * diuji end-to-end lewat HTTP nyata.
     */
    public function test_deactivating_plan_hides_it_from_active_scope_but_subscribed_entity_keeps_its_feature_limit(): void
    {
        $admin = $this->adminWithPlansManage();
        $this->galleryFeature();

        $plan = Plan::factory()->create(['is_active' => true, 'is_default' => false]);
        $plan->features()->attach($this->galleryFeature()->id, ['value' => 25, 'enabled' => true]);

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();
        $entity = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        // Sebelum dinonaktifkan: muncul di scope aktif.
        $this->assertTrue(Plan::active()->whereKey($plan->id)->exists());

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // PEMBANDING 1: hilang dari scope aktif (dasar daftar paket
        // publik, yang endpoint HTTP-nya belum ada di Phase 1/2 —
        // dicatat di laporan).
        $this->assertFalse(Plan::active()->whereKey($plan->id)->exists());

        // PEMBANDING 2 (wajib, CLAUDE.md tugas #5): entitas yang
        // SEDANG berlangganan paket ini TIDAK kehilangan fiturnya.
        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.gallery_limit', 25);
    }

    /**
     * `is_default`: mengubah paket LAIN jadi `is_default = true` harus
     * memindahkan flag itu dari paket default lama dalam satu
     * transaction (CLAUDE.md tugas #7) — tepat satu baris `true`
     * sesudahnya, bukan dua (yang akan dilempar balik oleh partial
     * unique index sebagai 500).
     */
    public function test_setting_is_default_on_another_plan_moves_default_flag_without_violating_unique_index(): void
    {
        $admin = $this->adminWithPlansManage();

        $oldDefault = Plan::factory()->create(['is_default' => true]);
        $newPlan = Plan::factory()->create(['is_default' => false]);

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$newPlan->ulid}", ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse($oldDefault->fresh()->is_default);
        $this->assertTrue($newPlan->fresh()->is_default);
        $this->assertSame(1, Plan::default()->count());
    }

    /**
     * `features.type` hanya `boolean`/`limit` (CLAUDE.md tugas #6).
     * Fitur bertipe `limit` tanpa `value` ditolak 422.
     */
    public function test_sync_features_rejects_limit_feature_without_value(): void
    {
        $admin = $this->adminWithPlansManage();
        $this->galleryFeature();

        $plan = Plan::factory()->create();

        $this->actingAs($admin)
            ->putJson("/api/admin/plans/{$plan->ulid}/features", [
                'features' => [
                    ['key' => 'gallery_max_photos'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['features.0.value']);
    }

    /**
     * Sabotase wajib dicatat di laporan jika ditemukan: FeatureResolver
     * tidak memeriksa `is_active` sama sekali (CLAUDE.md tugas #5)
     * — dibuktikan di sini langsung: paket TIDAK aktif yang entitas
     * berlangganan padanya tetap dibaca penuh oleh resolver via
     * endpoint publik entitas (bukan hanya tes unit resolver).
     */
    public function test_inactive_plan_is_still_fully_read_by_feature_resolver_for_its_subscriber(): void
    {
        $this->galleryFeature();

        $plan = Plan::factory()->create(['is_active' => false, 'is_default' => false]);
        $plan->features()->attach($this->galleryFeature()->id, ['value' => 9, 'enabled' => true]);

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $owner = User::factory()->create();
        $entity = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.gallery_limit', 9);
    }
}
