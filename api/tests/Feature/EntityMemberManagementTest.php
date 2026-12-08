<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET/POST/DELETE /api/entities/{ulid}/members (docs/api-contract.md
 * §6, butuh `entity.members.manage`) dan PUT/DELETE
 * .../members/{memberUlid}/permissions (owner saja, PRD §3.4).
 *
 * Setiap test adalah PEMBANDING, bukan assert tunggal (CLAUDE.md
 * "Testing").
 */
class EntityMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private EntityRole $ownerRole;

    private EntityRole $operatorRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerRole = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $this->operatorRole = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        $this->grantToRole($this->ownerRole, 'entity.members.manage');
    }

    private function grantToRole(EntityRole $role, string $slug): void
    {
        $permission = Permission::firstOrCreate(['slug' => $slug], ['scope' => 'entity', 'description' => $slug]);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
    }

    private function ownerFor(Entity $entity): User
    {
        $owner = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $owner->id,
            'entity_role_id' => $this->ownerRole->id, 'accepted_at' => now(),
        ]);

        return $owner;
    }

    /**
     * Pembanding: owner (punya entity.members.manage dari role) boleh
     * undang; operator TANPA izin itu (lantai sempit, PRD §3.2) ditolak
     * 403 pada aksi yang sama.
     */
    public function test_owner_can_invite_member_but_operator_without_permission_cannot(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $operatorUser = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $operatorUser->id,
            'entity_role_id' => $this->operatorRole->id, 'accepted_at' => now(),
        ]);

        $invitee = User::factory()->create();

        $this->actingAs($owner)
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $invitee->email])
            ->assertCreated();

        $anotherInvitee = User::factory()->create();

        $this->actingAs($operatorUser)
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $anotherInvitee->email])
            ->assertForbidden();
    }

    public function test_invited_member_has_no_permission_until_accepted(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $this->grantToRole($this->operatorRole, 'entity.gallery.manage');

        $invitee = User::factory()->create();
        $this->actingAs($owner)
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $invitee->email])
            ->assertCreated();

        $pendingMember = EntityMember::where('entity_id', $entity->id)->where('user_id', $invitee->id)->first();

        $this->assertNull($pendingMember->accepted_at, 'Undangan baru wajib accepted_at null.');
        $this->assertFalse($invitee->hasEntityPermission($entity, 'entity.gallery.manage'), 'Undangan belum diterima = tidak punya wewenang.');
    }

    /**
     * IDOR klasik: akun A (bukan anggota entitas B) mencoba mengirim id
     * entitas B ke endpoint members -> 403, bukan 200/404.
     */
    public function test_account_cannot_manage_members_of_an_entity_it_does_not_belong_to(): void
    {
        $entityOfB = Entity::factory()->create();
        $this->ownerFor($entityOfB);

        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->getJson("/api/entities/{$entityOfB->ulid}/members")
            ->assertForbidden();
    }

    /**
     * PRD §3.4: owner SAJA yang mengatur izin pengelola. Pembanding:
     * owner boleh grant, operator ber-izin `entity.members.manage`
     * (kalau ada) TETAP ditolak mengatur izin - dua wewenang berbeda.
     */
    public function test_only_owner_can_set_member_permission_even_operator_with_members_manage_cannot(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $this->grantToRole($this->operatorRole, 'entity.members.manage');

        $operatorWithMembersManage = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $operatorWithMembersManage->id,
            'entity_role_id' => $this->operatorRole->id, 'accepted_at' => now(),
        ]);

        $target = EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => User::factory()->create()->id,
            'entity_role_id' => $this->operatorRole->id, 'accepted_at' => now(),
        ]);

        $this->permission('entity.gallery.manage');

        // Owner boleh.
        $this->actingAs($owner)
            ->putJson("/api/entities/{$entity->ulid}/members/{$target->ulid}/permissions", [
                'permission' => 'entity.gallery.manage', 'effect' => 'grant',
            ])->assertOk();

        // Operator dengan entity.members.manage TETAP ditolak - bukan wewenangnya.
        $this->actingAs($operatorWithMembersManage)
            ->putJson("/api/entities/{$entity->ulid}/members/{$target->ulid}/permissions", [
                'permission' => 'entity.gallery.manage', 'effect' => 'deny',
            ])->assertForbidden();
    }

    private function permission(string $slug): Permission
    {
        return Permission::firstOrCreate(['slug' => $slug], ['scope' => 'entity', 'description' => $slug]);
    }

    public function test_removing_member_deletes_their_permission_overrides_too(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);
        $this->permission('entity.gallery.manage');

        $target = EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => User::factory()->create()->id,
            'entity_role_id' => $this->operatorRole->id, 'accepted_at' => now(),
        ]);

        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}/members/{$target->ulid}/permissions", [
            'permission' => 'entity.gallery.manage', 'effect' => 'grant',
        ])->assertOk();

        $this->actingAs($owner)
            ->deleteJson("/api/entities/{$entity->ulid}/members", ['member' => $target->ulid])
            ->assertNoContent();

        $this->assertDatabaseMissing('entity_members', ['id' => $target->id]);
        $this->assertDatabaseMissing('entity_member_permissions', ['entity_member_id' => $target->id]);
    }
}
