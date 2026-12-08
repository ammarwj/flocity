<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CLAUDE.md "Model data & kepemilikan": "pembuat entitas otomatis jadi
 * owner... satu akun bisa punya banyak entitas dengan paket berbeda".
 * Phase 1 tidak punya `plan`/`subscriptions`, jadi "paket berbeda"
 * diuji secara tidak langsung lewat memastikan kedua entitas terpisah
 * sempurna (tidak ada kolom paket apa pun di `users`).
 */
class EntityCrudTest extends TestCase
{
    use RefreshDatabase;

    private function ownerRole(): EntityRole
    {
        return EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    }

    private function grantProfileManage(EntityRole $role): void
    {
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.profile.manage'],
            ['scope' => 'entity', 'description' => 'Kelola profil']
        );

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
    }

    public function test_creating_entity_makes_creator_an_accepted_owner(): void
    {
        $role = $this->ownerRole();
        $this->grantProfileManage($role);
        $category = Category::factory()->create(['is_active' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/entities', [
            'name' => 'Warung Ibu Siti',
            'category' => $category->slug,
            'short_description' => 'Warung makan rumahan',
            'agree_terms' => true,
        ])->assertCreated();

        $entityUlid = $response->json('data.id');
        $this->assertNotNull($entityUlid);

        $member = EntityMember::query()
            ->join('entities', 'entities.id', '=', 'entity_members.entity_id')
            ->where('entities.ulid', $entityUlid)
            ->where('entity_members.user_id', $user->id)
            ->first();

        $this->assertNotNull($member, 'Pembuat entitas wajib tercatat sebagai anggota.');
        $this->assertNotNull($member->accepted_at, 'Pembuat entitas wajib accepted_at terisi, bukan undangan tertunda.');
        $this->assertTrue($user->fresh()->entityMembershipFor(Entity::where('ulid', $entityUlid)->first())->isRole('owner'));

        // CLAUDE.md invarian: TIDAK ADA kolom paket apa pun di users.
        $this->assertArrayNotHasKey('plan_id', $user->getAttributes());
        $this->assertArrayNotHasKey('subscription_status', $user->getAttributes());
    }

    public function test_one_account_can_hold_two_fully_independent_entities(): void
    {
        $role = $this->ownerRole();
        $this->grantProfileManage($role);
        $categoryA = Category::factory()->create(['is_active' => true]);
        $categoryB = Category::factory()->create(['is_active' => true]);
        $user = User::factory()->create();

        $entityA = $this->actingAs($user)->postJson('/api/entities', [
            'name' => 'UMKM A', 'category' => $categoryA->slug, 'agree_terms' => true,
        ])->assertCreated()->json('data.id');

        $entityB = $this->actingAs($user)->postJson('/api/entities', [
            'name' => 'UMKM B', 'category' => $categoryB->slug, 'agree_terms' => true,
        ])->assertCreated()->json('data.id');

        $this->assertNotSame($entityA, $entityB);

        $list = $this->actingAs($user)->getJson('/api/entities')->assertOk()->json('data');
        $ids = collect($list)->pluck('id')->all();

        $this->assertContains($entityA, $ids);
        $this->assertContains($entityB, $ids);
    }

    public function test_creating_entity_without_agreeing_to_terms_is_rejected_with_422(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/entities', [
            'name' => 'Tanpa Persetujuan',
            'category' => $category->slug,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['agree_terms']);
    }

    /**
     * Pembanding wewenang: pemilik dengan `entity.profile.manage` boleh
     * ubah nama, anggota TANPA izin itu (operator lantai sempit)
     * ditolak 403 pada aksi yang sama persis.
     */
    public function test_member_with_profile_permission_can_update_but_member_without_cannot(): void
    {
        $ownerRole = $this->ownerRole();
        $this->grantProfileManage($ownerRole);
        $operatorRole = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);
        // operatorRole sengaja TIDAK diberi entity.profile.manage - lantai sempit.

        $category = Category::factory()->create(['is_active' => true]);
        $owner = User::factory()->create();
        $entityId = $this->actingAs($owner)->postJson('/api/entities', [
            'name' => 'Toko Pembanding', 'category' => $category->slug, 'agree_terms' => true,
        ])->assertCreated()->json('data.id');

        $entity = Entity::where('ulid', $entityId)->first();

        $operatorUser = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $operatorUser->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        // Owner boleh.
        $this->actingAs($owner)
            ->putJson("/api/entities/{$entityId}", ['name' => 'Toko Pembanding Baru'])
            ->assertOk();

        // Operator tanpa izin profil ditolak.
        $this->actingAs($operatorUser)
            ->putJson("/api/entities/{$entityId}", ['name' => 'Dicoba Operator'])
            ->assertForbidden();
    }
}
