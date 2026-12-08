<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Sama dengan EntityIsolationTest, tapi lewat token JWT bearer
 * sungguhan (bukan actingAs() sesi) — membuktikan EntityPolicy/
 * scopeAccessibleBy() yang sudah ada tetap jadi penjawab tunggal saat
 * jalur masuknya berganti dari session guard ke guard `api` JWT
 * (CLAUDE.md: "jangan tulis ulang logikanya di tempat lain").
 */
class EntityIsolationViaJwtTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_a_token_cannot_access_user_b_entity(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $entityOfB = Entity::factory()->create(['status' => 'draft']);
        EntityMember::create([
            'entity_id' => $entityOfB->id,
            'user_id' => $userB->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $tokenA = JWTAuth::fromUser($userA);

        $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->getJson("/api/entities/{$entityOfB->slug}")
            ->assertForbidden();
    }
}
