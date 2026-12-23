<?php

namespace Tests\Feature;

use App\Http\Middleware\RejectImpersonation;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Menerima dan menolak undangan pengelola (`/api/invitations`).
 *
 * Sebelum endpoint ini ada, `accepted_at` tidak pernah bisa terisi untuk
 * siapa pun selain pembuat entitas: setiap undangan tertunda selamanya,
 * dan "satu entitas bisa punya beberapa pengelola" (PRD §19 poin 6) tidak
 * pernah benar-benar jalan.
 *
 * Setiap test MEMBANDINGKAN orang yang diundang dengan orang lain pada
 * undangan yang sama. Menguji yang diundang saja akan hijau walau
 * siapa pun bisa menerima undangan siapa pun, dan itu berarti siapa pun
 * yang menebak satu ulid jadi pengelola entitas orang lain.
 */
class InvitationAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private EntityRole $operatorRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
    }

    private function invite(Entity $entity, User $user): EntityMember
    {
        return EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $this->operatorRole->id,
            'accepted_at' => null,
        ]);
    }

    private function regularUser(): User
    {
        return User::factory()->create(['platform_role_id' => null]);
    }

    public function test_invitee_accepts_and_gains_access_while_another_account_gets_404(): void
    {
        $entity = Entity::factory()->create(['status' => 'draft']);
        $invitee = $this->regularUser();
        $stranger = $this->regularUser();
        $member = $this->invite($entity, $invitee);

        // Pembanding: akun lain yang tahu ulid undangan.
        $this->actingAs($stranger)
            ->postJson("/api/invitations/{$member->ulid}/accept")
            ->assertNotFound();
        $this->assertNull($member->fresh()->accepted_at);

        // Sebelum menerima, undangan bukan keanggotaan.
        $this->actingAs($invitee)->getJson("/api/entities/{$entity->ulid}")->assertForbidden();

        $this->actingAs($invitee)
            ->postJson("/api/invitations/{$member->ulid}/accept")
            ->assertOk()
            ->assertJsonPath('data.entity_id', $entity->ulid);

        $this->assertNotNull($member->fresh()->accepted_at);
        $this->actingAs($invitee)->getJson("/api/entities/{$entity->ulid}")->assertOk();
        $this->actingAs($stranger)->getJson("/api/entities/{$entity->ulid}")->assertForbidden();
    }

    public function test_index_lists_only_my_pending_invitations_without_draft_content(): void
    {
        $me = $this->regularUser();
        $other = $this->regularUser();

        // Dua baris milik saya: endpoint daftar selalu diuji dengan minimal
        // dua baris (CLAUDE.md, pelajaran Resource baris kedua).
        $first = Entity::factory()->create(['name' => 'Toko Satu', 'short_description' => 'rahasia draft satu']);
        $second = Entity::factory()->create(['name' => 'Toko Dua', 'short_description' => 'rahasia draft dua']);
        $this->invite($first, $me);
        $this->invite($second, $me);

        // Bukan milik saya, dan milik saya yang sudah diterima.
        $this->invite(Entity::factory()->create(['name' => 'Toko Orang']), $other);
        $accepted = $this->invite(Entity::factory()->create(['name' => 'Toko Diterima']), $me);
        $accepted->forceFill(['accepted_at' => now()])->save();

        $response = $this->actingAs($me)->getJson('/api/invitations')->assertOk();

        $names = collect($response->json('data'))->pluck('entity.name')->sort()->values()->all();
        $this->assertSame(['Toko Dua', 'Toko Satu'], $names);

        $body = $response->getContent();
        $this->assertStringNotContainsString('rahasia draft', $body);
        foreach ($response->json('data') as $row) {
            $this->assertSame(['id', 'entity', 'role', 'invited_by', 'invited_at'], array_keys($row));
            $this->assertSame(['id', 'name', 'category'], array_keys($row['entity']));
        }
    }

    public function test_decline_deletes_only_my_invitation(): void
    {
        $entity = Entity::factory()->create();
        $invitee = $this->regularUser();
        $stranger = $this->regularUser();
        $member = $this->invite($entity, $invitee);

        $this->actingAs($stranger)->deleteJson("/api/invitations/{$member->ulid}")->assertNotFound();
        $this->assertDatabaseHas('entity_members', ['id' => $member->id]);

        $this->actingAs($invitee)->deleteJson("/api/invitations/{$member->ulid}")->assertNoContent();
        $this->assertDatabaseMissing('entity_members', ['id' => $member->id]);

        $this->assertSame(1, AuditLog::where('action', 'entity.member.declined')->where('actor_id', $invitee->id)->count());
    }

    public function test_accepted_membership_cannot_be_declined_through_invitations(): void
    {
        // Jalur "tolak" bukan jalur "keluar dari entitas": keanggotaan yang
        // sudah diterima tidak boleh terhapus lewat sini.
        $entity = Entity::factory()->create();
        $user = $this->regularUser();
        $member = $this->invite($entity, $user);
        $member->forceFill(['accepted_at' => now()])->save();

        $this->actingAs($user)->deleteJson("/api/invitations/{$member->ulid}")->assertNotFound();
        $this->assertDatabaseHas('entity_members', ['id' => $member->id]);
    }

    public function test_accepting_twice_writes_one_audit_row_with_the_invitee_as_actor(): void
    {
        $entity = Entity::factory()->create();
        $invitee = $this->regularUser();
        $member = $this->invite($entity, $invitee);

        $this->actingAs($invitee)->postJson("/api/invitations/{$member->ulid}/accept")->assertOk();
        $this->actingAs($invitee)->postJson("/api/invitations/{$member->ulid}/accept")->assertNotFound();

        $rows = AuditLog::where('action', 'entity.member.accepted')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($invitee->id, $rows->first()->actor_id);
    }

    public function test_invitation_to_a_deleted_entity_is_neither_listed_nor_acceptable(): void
    {
        $live = Entity::factory()->create(['name' => 'Masih Ada']);
        $gone = Entity::factory()->create(['name' => 'Sudah Dihapus']);
        $invitee = $this->regularUser();
        $this->invite($live, $invitee);
        $goneInvite = $this->invite($gone, $invitee);
        $gone->delete();

        $this->actingAs($invitee)->getJson('/api/invitations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entity.name', 'Masih Ada');

        $this->actingAs($invitee)->postJson("/api/invitations/{$goneInvite->ulid}/accept")->assertNotFound();
    }

    public function test_impersonating_super_admin_cannot_accept_but_the_owner_of_the_account_can(): void
    {
        $superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $permission = Permission::firstOrCreate(['slug' => 'users.impersonate'], ['scope' => 'platform', 'description' => 'users.impersonate']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $superRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
        $super = User::factory()->create(['platform_role_id' => $superRole->id]);

        $invitee = $this->regularUser();
        $member = $this->invite(Entity::factory()->create(), $invitee);

        JWTAuth::factory()->emptyClaims();
        $impToken = $this->withToken(JWTAuth::fromUser($super))
            ->postJson("/api/admin/users/{$invitee->ulid}/impersonate")
            ->assertOk()
            ->json('access_token');
        $this->forgetAuthState();

        // Pesan middleware, bukan hanya status: 403 dari tempat lain tidak
        // membuktikan `not.impersonating` terpasang.
        $this->withToken($impToken)
            ->postJson("/api/invitations/{$member->ulid}/accept")
            ->assertForbidden()
            ->assertJsonPath('message', RejectImpersonation::MESSAGE);
        $this->assertNull($member->fresh()->accepted_at);
        $this->forgetAuthState();

        $this->withToken(JWTAuth::fromUser($invitee))
            ->postJson("/api/invitations/{$member->ulid}/accept")
            ->assertOk();
        $this->assertNotNull($member->fresh()->accepted_at);
    }

    public function test_anonymous_request_is_rejected(): void
    {
        $this->getJson('/api/invitations')->assertUnauthorized();
    }

    /** Lihat ImpersonationTest::forgetAuthState(). */
    private function forgetAuthState(): void
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        JWTAuth::factory()->emptyClaims();
    }
}
