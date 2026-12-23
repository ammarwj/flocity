<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\User;
use App\Notifications\EntityInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Undangan lewat email (keputusan user 2026-12-23): owner mengundang email
 * apa pun, akun dibuat kalau belum ada, tautan di email membawa operator
 * ke "buat kata sandi" lalu langsung ke entitasnya.
 *
 * Setiap test membandingkan dua subjek. Yang paling penting:
 * - akun baru vs akun lama pada `complete`: tautan TIDAK boleh mengganti
 *   kata sandi akun yang sudah dipakai (itu pengambilalihan lewat kotak surat);
 * - akun ber-kata-sandi-awal vs akun biasa pada endpoint yang sama: kunci
 *   `EnsurePasswordChanged` harus benar-benar membedakan keduanya.
 */
class EmailInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULT_PASSWORD = 'AwalUndangan-uji';

    private EntityRole $ownerRole;

    protected function setUp(): void
    {
        parent::setUp();

        config(['invitations.default_password' => self::DEFAULT_PASSWORD, 'invitations.ttl_days' => 7]);

        $this->ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        EntityRole::factory()->create(['slug' => 'operator']);

        $permission = Permission::firstOrCreate(['slug' => 'entity.members.manage'], ['scope' => 'entity', 'description' => 'x']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $this->ownerRole->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
    }

    /** @return array{0: Entity, 1: User} */
    private function entityWithOwner(): array
    {
        $entity = Entity::factory()->create(['name' => 'Toko Undangan']);
        $owner = User::factory()->create(['platform_role_id' => null]);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $this->ownerRole->id,
            'accepted_at' => now(),
        ]);

        return [$entity, $owner];
    }

    /** Undang lalu kembalikan token mentah dari notifikasi yang terkirim. */
    private function inviteAndCaptureToken(Entity $entity, User $owner, string $email): string
    {
        Notification::fake();

        $this->actingAs($owner)
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $email, 'name' => 'Budi Operator'])
            ->assertCreated();

        $token = null;
        Notification::assertSentTo(
            User::where('email', $email)->firstOrFail(),
            EntityInvitationNotification::class,
            function (EntityInvitationNotification $n) use (&$token) {
                $token = $n->token;

                return true;
            }
        );

        return $token;
    }

    private function forgetAuthState(): void
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        JWTAuth::factory()->emptyClaims();
    }

    private function tokenFor(User $user): string
    {
        $this->forgetAuthState();

        return JWTAuth::fromUser($user);
    }

    public function test_unknown_email_gets_an_account_with_the_default_password_and_known_email_does_not(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $existing = User::factory()->create(['email' => 'lama@contoh.id', 'platform_role_id' => null]);
        $existingHash = $existing->password_hash;

        $this->inviteAndCaptureToken($entity, $owner, 'baru@contoh.id');
        $this->inviteAndCaptureToken($entity, $owner, 'lama@contoh.id');

        $new = User::where('email', 'baru@contoh.id')->firstOrFail();
        $this->assertTrue($new->must_change_password);
        $this->assertSame('Budi Operator', $new->name);
        $this->assertTrue(Hash::check(self::DEFAULT_PASSWORD, $new->password_hash));
        $this->assertNull($new->email_verified_at);

        // Pembanding: akun lama tidak disentuh sama sekali.
        $existing->refresh();
        $this->assertFalse($existing->must_change_password);
        $this->assertSame($existingHash, $existing->password_hash);
        $this->assertSame(1, User::where('email', 'lama@contoh.id')->count());
    }

    public function test_without_a_configured_default_the_new_account_gets_an_unknowable_password(): void
    {
        config(['invitations.default_password' => null]);
        [$entity, $owner] = $this->entityWithOwner();

        $token = $this->inviteAndCaptureToken($entity, $owner, 'acak@contoh.id');

        $user = User::where('email', 'acak@contoh.id')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertFalse(Hash::check(self::DEFAULT_PASSWORD, $user->password_hash));
        $this->assertFalse(Hash::check('', $user->password_hash));

        // Tautan tetap jalan: ia satu-satunya jalan masuk.
        $this->getJson("/api/invitation-links/{$token}")->assertOk()->assertJsonPath('data.needs_password', true);
    }

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $token = $this->inviteAndCaptureToken($entity, $owner, 'hash@contoh.id');

        $this->assertDatabaseMissing('entity_members', ['invitation_token_hash' => $token]);
        $this->assertDatabaseHas('entity_members', ['invitation_token_hash' => hash('sha256', $token)]);
    }

    public function test_link_shows_the_invitation_while_wrong_and_expired_tokens_get_the_same_404(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $token = $this->inviteAndCaptureToken($entity, $owner, 'tautan@contoh.id');

        $this->getJson("/api/invitation-links/{$token}")
            ->assertOk()
            ->assertJsonPath('data.entity.name', 'Toko Undangan')
            ->assertJsonPath('data.email', 'tautan@contoh.id')
            ->assertJsonMissingPath('data.entity.short_description');

        $wrong = $this->getJson('/api/invitation-links/'.str_repeat('a', 64))->assertNotFound()->json('message');

        $this->travel(8)->days();
        $expired = $this->getJson("/api/invitation-links/{$token}")->assertNotFound()->json('message');

        $this->assertSame($wrong, $expired);
    }

    public function test_link_lifetime_follows_config(): void
    {
        // Nilai "hidup di satu tempat" diuji dengan mengubah tempat itu.
        config(['invitations.ttl_days' => 2]);
        [$entity, $owner] = $this->entityWithOwner();
        $token = $this->inviteAndCaptureToken($entity, $owner, 'ttl@contoh.id');

        $this->travel(1)->days();
        $this->getJson("/api/invitation-links/{$token}")->assertOk();
        $this->travel(2)->days();
        $this->getJson("/api/invitation-links/{$token}")->assertNotFound();
    }

    public function test_new_account_completes_once_and_lands_on_the_entity(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $token = $this->inviteAndCaptureToken($entity, $owner, 'selesai@contoh.id');

        $this->postJson("/api/invitation-links/{$token}/complete", [
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])
            ->assertOk()
            ->assertJsonPath('entity_id', $entity->ulid)
            ->assertJsonPath('user.must_change_password', false)
            ->assertJsonStructure(['access_token', 'expires_in']);

        $user = User::where('email', 'selesai@contoh.id')->firstOrFail();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('sandi-baru-123', $user->password_hash));

        $member = EntityMember::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($member->accepted_at);
        $this->assertNull($member->invitation_token_hash);

        // Sekali pakai.
        $this->postJson("/api/invitation-links/{$token}/complete", [
            'password' => 'sandi-lain-456',
            'password_confirmation' => 'sandi-lain-456',
        ])->assertNotFound();
        $this->assertTrue(Hash::check('sandi-baru-123', $user->fresh()->password_hash));

        $this->assertSame(1, AuditLog::where('action', 'auth.initial_password_set')->where('actor_id', $user->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'entity.member.accepted')->where('actor_id', $user->id)->count());
    }

    public function test_link_cannot_set_the_password_of_an_existing_account(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $existing = User::factory()->create(['email' => 'punya@contoh.id', 'platform_role_id' => null]);
        $hash = $existing->password_hash;
        $token = $this->inviteAndCaptureToken($entity, $owner, 'punya@contoh.id');

        $this->getJson("/api/invitation-links/{$token}")->assertJsonPath('data.needs_password', false);

        $this->postJson("/api/invitation-links/{$token}/complete", [
            'password' => 'diambil-alih-1',
            'password_confirmation' => 'diambil-alih-1',
        ])->assertStatus(409);

        $this->assertSame($hash, $existing->fresh()->password_hash);
        $this->assertNull(EntityMember::where('user_id', $existing->id)->firstOrFail()->accepted_at);
    }

    public function test_existing_account_accepts_by_link_while_another_account_gets_404(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $invitee = User::factory()->create(['email' => 'diundang@contoh.id', 'platform_role_id' => null]);
        $other = User::factory()->create(['platform_role_id' => null]);
        $token = $this->inviteAndCaptureToken($entity, $owner, 'diundang@contoh.id');

        $this->actingAs($other)->postJson("/api/invitation-links/{$token}/accept")->assertNotFound();
        $this->assertNull(EntityMember::where('user_id', $invitee->id)->firstOrFail()->accepted_at);

        $this->actingAs($invitee)
            ->postJson("/api/invitation-links/{$token}/accept")
            ->assertOk()
            ->assertJsonPath('data.entity_id', $entity->ulid);
        $this->assertNotNull(EntityMember::where('user_id', $invitee->id)->firstOrFail()->accepted_at);
    }

    public function test_inviting_again_replaces_the_link(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $first = $this->inviteAndCaptureToken($entity, $owner, 'ulang@contoh.id');
        $second = $this->inviteAndCaptureToken($entity, $owner, 'ulang@contoh.id');

        $this->assertNotSame($first, $second);
        $this->getJson("/api/invitation-links/{$first}")->assertNotFound();
        $this->getJson("/api/invitation-links/{$second}")->assertOk();
        $this->assertSame(1, EntityMember::whereHas('user', fn ($q) => $q->where('email', 'ulang@contoh.id'))->count());
    }

    public function test_inviting_an_accepted_member_is_rejected(): void
    {
        [$entity, $owner] = $this->entityWithOwner();

        Notification::fake();
        $this->actingAs($owner)
            ->postJson("/api/entities/{$entity->ulid}/members", ['email' => $owner->email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
        Notification::assertNothingSent();
    }

    public function test_default_password_session_is_locked_until_a_new_password_is_set_while_a_normal_account_is_not(): void
    {
        [$entity, $owner] = $this->entityWithOwner();
        $this->inviteAndCaptureToken($entity, $owner, 'terkunci@contoh.id');
        $locked = User::where('email', 'terkunci@contoh.id')->firstOrFail();

        // Masuk dengan kata sandi awal berhasil, dan flag-nya terlihat.
        $this->forgetAuthState();
        $login = $this->postJson('/api/auth/login', ['email' => 'terkunci@contoh.id', 'password' => self::DEFAULT_PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
        $lockedToken = $login->json('access_token');

        $this->forgetAuthState();
        $this->withToken($lockedToken)->getJson('/api/entities')
            ->assertForbidden()
            ->assertJsonPath('message', EnsurePasswordChanged::MESSAGE)
            ->assertJsonPath('code', EnsurePasswordChanged::CODE);

        // Pembanding: akun biasa pada endpoint yang sama.
        $this->withToken($this->tokenFor($owner))->getJson('/api/entities')->assertOk();

        // `me` tetap terbuka supaya web tahu harus ke mana.
        $this->forgetAuthState();
        $this->withToken($lockedToken)->getJson('/api/auth/me')->assertOk();

        // Kata sandi awal ditolak sebagai kata sandi baru.
        $this->forgetAuthState();
        $this->withToken($lockedToken)->postJson('/api/account/initial-password', [
            'password' => self::DEFAULT_PASSWORD,
            'password_confirmation' => self::DEFAULT_PASSWORD,
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->forgetAuthState();
        $fresh = $this->withToken($lockedToken)->postJson('/api/account/initial-password', [
            'password' => 'sandi-sendiri-9',
            'password_confirmation' => 'sandi-sendiri-9',
        ])->assertOk()->json('access_token');

        $this->assertFalse($locked->fresh()->must_change_password);

        $this->forgetAuthState();
        $this->withToken($fresh)->getJson('/api/entities')->assertOk();
    }

    public function test_initial_password_endpoint_refuses_normal_accounts(): void
    {
        [, $owner] = $this->entityWithOwner();
        $hash = $owner->password_hash;

        $this->withToken($this->tokenFor($owner))->postJson('/api/account/initial-password', [
            'password' => 'tanpa-sandi-lama',
            'password_confirmation' => 'tanpa-sandi-lama',
        ])->assertStatus(409);

        $this->assertSame($hash, $owner->fresh()->password_hash);
    }

    public function test_public_routes_stay_open_for_a_locked_token(): void
    {
        $locked = User::factory()->create(['platform_role_id' => null, 'must_change_password' => true]);

        $this->withToken($this->tokenFor($locked))->getJson('/api/categories')->assertOk();
    }
}
