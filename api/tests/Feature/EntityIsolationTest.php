<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan (a) CLAUDE.md "Model data & kepemilikan" — akun A akses
 * entitas miliknya vs entitas milik akun B lewat endpoint yang
 * menerima entity id. Satu allow/200, satu deny/403. Test satu akun
 * saja akan hijau walau gate tidak pernah dieksekusi; di sini KEDUA
 * sisi dibuktikan dalam satu test.
 */
class EntityIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_can_view_own_entity_but_not_another_accounts_entity(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $entityOfA = Entity::factory()->create(['status' => 'draft']);
        EntityMember::create([
            'entity_id' => $entityOfA->id,
            'user_id' => $userA->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $entityOfB = Entity::factory()->create(['status' => 'draft']);
        EntityMember::create([
            'entity_id' => $entityOfB->id,
            'user_id' => $userB->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        // Akun A membuka entitasnya sendiri -> allow.
        $this->actingAs($userA)
            ->getJson("/api/entities/{$entityOfA->slug}")
            ->assertOk();

        // Akun A mengirim id entitas milik akun B -> deny, IDOR klasik.
        $this->actingAs($userA)
            ->getJson("/api/entities/{$entityOfB->slug}")
            ->assertForbidden();
    }

    public function test_accessible_entities_scope_only_returns_entities_the_user_is_member_of(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $entityOfA = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entityOfA->id,
            'user_id' => $userA->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $entityOfB = Entity::factory()->create();
        EntityMember::create([
            'entity_id' => $entityOfB->id,
            'user_id' => $userB->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $idsForA = $userA->accessibleEntities()->pluck('id')->all();

        $this->assertSame([$entityOfA->id], $idsForA);
        $this->assertNotContains($entityOfB->id, $idsForA);
    }
}
