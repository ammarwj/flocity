<?php

namespace Tests\Feature;

use App\Models\EntityMember;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-17: `EntityMemberPolicy::before()` ditutup —
 * pola keempat (dan terakhir) yang meloloskan staf platform menulis data
 * entitas. Sebelumnya `entities.manage` → `true` untuk SEMUA ability.
 *
 * Setiap test PEMBANDING satu endpoint: staf platform TANPA keanggotaan
 * (super admin — pemegang seluruh permission platform, subjek terkuat)
 * vs owner. Dan setiap penolakan memeriksa DATA-nya tidak berubah, bukan
 * hanya status.
 *
 * Rantai yang diuji sebagai satu kesatuan (`test_platform_staff_cannot_
 * invite_self_and_reach_form_submissions`): satu akun platform mengundang
 * DIRINYA SENDIRI → pengelola entitas mana pun → membaca data warga.
 */
class EntityMemberPlatformStaffTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    private function entityWithOwner(): array
    {
        $entity = $this->makeEntity();
        $owner = $this->memberOf($entity, 'owner');

        return [$entity, $owner];
    }

    public function test_platform_super_admin_cannot_list_members_but_owner_can(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $super = $this->platformUser('super_admin');

        $this->actingAs($super, 'api')->getJson("/api/entities/{$entity->ulid}/members")->assertForbidden();
        $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}/members")->assertOk();
    }

    public function test_platform_super_admin_cannot_invite_but_owner_can(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $super = $this->platformUser('super_admin');

        $asSuper = $this->actingAs($super, 'api')
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $super->email]);

        $invitee = User::factory()->create();
        $asOwner = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $invitee->email]);

        $asSuper->assertForbidden();
        $asOwner->assertCreated();

        $this->assertDatabaseMissing('entity_members', ['entity_id' => $entity->id, 'user_id' => $super->id]);
        $this->assertDatabaseHas('entity_members', ['entity_id' => $entity->id, 'user_id' => $invitee->id]);
    }

    public function test_platform_super_admin_cannot_remove_a_member_but_owner_can(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $operatorUser = $this->memberOf($entity, 'operator');
        $super = $this->platformUser('super_admin');

        $operator = EntityMember::where('entity_id', $entity->id)->where('user_id', $operatorUser->id)->firstOrFail();
        $ownerRow = EntityMember::where('entity_id', $entity->id)->where('user_id', $owner->id)->firstOrFail();

        // Staf platform mencoba mengeluarkan operator MAUPUN owner.
        $this->actingAs($super, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/members", ['member' => $operator->ulid])
            ->assertForbidden();
        $this->actingAs($super, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/members", ['member' => $ownerRow->ulid])
            ->assertForbidden();

        $this->assertDatabaseHas('entity_members', ['id' => $operator->id]);
        $this->assertDatabaseHas('entity_members', ['id' => $ownerRow->id]);

        // Pembanding: owner yang sama mengeluarkan operator → sah.
        $this->actingAs($owner, 'api')
            ->deleteJson("/api/entities/{$entity->ulid}/members", ['member' => $operator->ulid])
            ->assertNoContent();
        $this->assertDatabaseMissing('entity_members', ['id' => $operator->id]);
    }

    public function test_platform_super_admin_cannot_set_or_clear_member_permissions_but_owner_can(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $operatorUser = $this->memberOf($entity, 'operator');
        $operator = EntityMember::where('user_id', $operatorUser->id)->firstOrFail();
        $super = $this->platformUser('super_admin');

        $url = "/api/entities/{$entity->ulid}/members/{$operator->ulid}/permissions";
        $payload = ['permission' => 'entity.forms.submissions.view', 'effect' => 'grant'];

        $this->actingAs($super, 'api')->putJson($url, $payload)->assertForbidden();
        $this->assertDatabaseCount('entity_member_permissions', 0);

        $this->actingAs($owner, 'api')->putJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('entity_member_permissions', 1);

        $this->actingAs($super, 'api')
            ->deleteJson($url, ['permission' => 'entity.forms.submissions.view'])
            ->assertForbidden();
        $this->assertDatabaseCount('entity_member_permissions', 1);
    }

    /**
     * Pembanding dua sumbu pada seluruh keanggotaan: admin platform
     * yang DIBERI `entities.manage` (jalur yang dulu dibaca `before()`)
     * sama saja dengan super admin — izin platform tidak menjadi izin
     * keanggotaan.
     */
    public function test_platform_admin_granted_entities_manage_is_still_not_an_entity_member_authority(): void
    {
        [$entity] = $this->entityWithOwner();
        $admin = $this->platformUser('admin');
        $permissionId = Permission::where('slug', 'entities.manage')->value('id');
        DB::table('user_platform_permissions')->insert([
            'user_id' => $admin->id, 'permission_id' => $permissionId, 'effect' => 'grant',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertTrue($admin->fresh()->hasPlatformPermission('entities.manage'));

        $this->actingAs($admin, 'api')->getJson("/api/entities/{$entity->ulid}/members")->assertForbidden();
    }

    /**
     * RANTAI: mengundang diri sendiri → menerima → membaca kiriman
     * formulir warga. Putusnya rantai di langkah pertama adalah yang
     * diuji; langkah ketiga dipertahankan sebagai bukti apa yang dilindungi
     * (anggota yang sah dengan izin membaca → 200).
     */
    public function test_platform_staff_cannot_invite_self_and_reach_form_submissions(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $this->givePlan($entity);
        $form = $this->makeForm($entity);
        $submission = $this->makeSubmission($form, 'Data Pribadi Warga');
        $super = $this->platformUser('super_admin');

        // Langkah 1: undang diri sendiri → ditolak, tidak ada baris.
        $this->actingAs($super, 'api')
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $super->email])
            ->assertForbidden();
        $this->assertSame(0, EntityMember::where('user_id', $super->id)->count());

        // Langkah 3: tanpa keanggotaan, kiriman tertutup.
        $this->actingAs($super, 'api')->getJson("/api/submissions/{$submission->ulid}")->assertForbidden();
        $this->actingAs($super, 'api')
            ->getJson("/api/entities/{$entity->ulid}/forms/{$form->ulid}/submissions")
            ->assertForbidden();

        // Pembanding: owner sah membaca kiriman yang sama.
        $this->actingAs($owner, 'api')->getJson("/api/submissions/{$submission->ulid}")->assertOk();
    }
}
