<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * `POST /api/admin/users` (keputusan user 2026-12-23). Seeder SUNGGUHAN,
 * bukan permission yang disuntik: yang dibuktikan termasuk bahwa
 * `users.create` tidak ada di lantai role `admin`.
 *
 * Pasangan pembanding:
 *  - super admin 201 vs admin polos 403, payload identik
 *  - admin yang DIBERI `users.create` bisa membuat akun biasa, tetapi
 *    tidak bisa membuat akun ber-role platform (lapis `managePlatformRole`)
 *  - admin dengan `deny` walau sudah grant di tempat lain tetap ditolak
 *  - pengelola entitas (bukan staf) berhenti di EnsurePlatformStaff,
 *    dibuktikan lewat PESAN middleware, bukan angka 403
 */
class AdminUserCreateTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->super = User::factory()->create(['platform_role_id' => $this->roleId('super_admin')]);
        $this->admin = User::factory()->create(['platform_role_id' => $this->roleId('admin')]);
    }

    public function test_super_admin_creates_user_but_plain_admin_is_refused_with_same_payload(): void
    {
        $payload = $this->payload('warga@contoh.id');

        $this->actingAs($this->admin)
            ->postJson('/api/admin/users', $payload)
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'warga@contoh.id']);

        $response = $this->actingAs($this->super)
            ->postJson('/api/admin/users', $payload)
            ->assertCreated()
            ->assertJsonPath('data.email', 'warga@contoh.id')
            ->assertJsonPath('data.platform_role', null)
            ->assertJsonPath('data.status', 'active');

        $created = User::where('email', 'warga@contoh.id')->firstOrFail();

        // Sandi tersimpan ter-hash dan bisa dipakai login; tidak pernah ikut di response.
        $this->assertNotSame('rahasia-awal-123', $created->password_hash);
        $this->assertTrue(Hash::check('rahasia-awal-123', $created->password_hash));
        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('rahasia-awal-123', $response->getContent());

        // Identifier publik ULID, bukan PK auto-increment.
        $this->assertSame($created->ulid, $response->json('data.id'));

        Notification::assertSentTo($created, VerifyEmail::class);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->super->id,
            'action' => 'user.created',
            'subject_id' => $created->id,
        ]);
    }

    public function test_created_account_can_log_in_with_initial_password(): void
    {
        $this->actingAs($this->super)
            ->postJson('/api/admin/users', $this->payload('login@contoh.id'))
            ->assertCreated();

        auth()->forgetGuards();

        $this->postJson('/api/auth/login', ['email' => 'login@contoh.id', 'password' => 'rahasia-awal-123'])
            ->assertOk()
            ->assertJsonStructure(['access_token']);

        $this->postJson('/api/auth/login', ['email' => 'login@contoh.id', 'password' => 'salah-sandi-999'])
            ->assertStatus(401);
    }

    public function test_super_admin_can_create_platform_admin_directly(): void
    {
        $this->actingAs($this->super)
            ->postJson('/api/admin/users', $this->payload('staf@contoh.id') + ['platform_role' => 'admin'])
            ->assertCreated()
            ->assertJsonPath('data.platform_role', 'admin')
            ->assertJsonPath('data.is_platform_staff', true);

        $this->assertSame(
            $this->roleId('admin'),
            User::where('email', 'staf@contoh.id')->value('platform_role_id')
        );

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->super->id,
            'action' => 'user.created',
        ]);
    }

    /**
     * Wewenang dari izin per-anggota, bukan dari nama role: admin yang
     * diberi `users.create` lolos untuk akun biasa. Tetapi role platform
     * saat membuat akun tetap privilese super admin murni.
     */
    public function test_admin_granted_users_create_can_create_plain_user_but_not_platform_staff(): void
    {
        $granted = User::factory()->create(['platform_role_id' => $this->roleId('admin')]);
        $this->override($granted, 'users.create', 'grant');

        $this->actingAs($granted)
            ->postJson('/api/admin/users', $this->payload('biasa@contoh.id'))
            ->assertCreated()
            ->assertJsonPath('data.platform_role', null);

        $this->actingAs($granted)
            ->postJson('/api/admin/users', $this->payload('naik@contoh.id') + ['platform_role' => 'admin'])
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'naik@contoh.id']);

        // Pembanding: admin ber-role identik TANPA grant tetap ditolak.
        $this->actingAs($this->admin)
            ->postJson('/api/admin/users', $this->payload('lain@contoh.id'))
            ->assertForbidden();
    }

    public function test_admin_with_deny_override_is_refused(): void
    {
        $denied = User::factory()->create(['platform_role_id' => $this->roleId('admin')]);
        $this->override($denied, 'users.create', 'deny');

        $this->actingAs($denied)
            ->postJson('/api/admin/users', $this->payload('tolak@contoh.id'))
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'tolak@contoh.id']);
    }

    public function test_entity_manager_is_stopped_by_platform_staff_gate_message(): void
    {
        $owner = User::factory()->create(['platform_role_id' => null]);

        $this->actingAs($owner)
            ->postJson('/api/admin/users', $this->payload('x@contoh.id'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya staf platform yang dapat mengakses area ini.');

        // Pembanding: admin platform melewati middleware dan ditolak POLICY,
        // jadi pesannya berbeda. Kalau sama, middleware-nya kode mati.
        $adminMessage = $this->actingAs($this->admin)
            ->postJson('/api/admin/users', $this->payload('y@contoh.id'))
            ->assertForbidden()
            ->json('message');
        $this->assertNotSame('Hanya staf platform yang dapat mengakses area ini.', $adminMessage);
    }

    public function test_anonymous_request_is_unauthenticated(): void
    {
        $this->postJson('/api/admin/users', $this->payload('anon@contoh.id'))->assertUnauthorized();
        $this->assertDatabaseMissing('users', ['email' => 'anon@contoh.id']);
    }

    public function test_validation_rejects_duplicate_email_case_insensitive_and_weak_password(): void
    {
        User::factory()->create(['email' => 'ada@contoh.id']);

        $this->actingAs($this->super)
            ->postJson('/api/admin/users', $this->payload('ADA@contoh.id'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->actingAs($this->super)
            ->postJson('/api/admin/users', [
                'name' => 'Pendek',
                'email' => 'pendek@contoh.id',
                'password' => 'abc',
                'password_confirmation' => 'abc',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->actingAs($this->super)
            ->postJson('/api/admin/users', ['name' => 'Beda', 'email' => 'beda@contoh.id', 'password' => 'rahasia-awal-123', 'password_confirmation' => 'lain-lagi-123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_confirmation'])
            ->assertJsonMissingValidationErrors(['password']);

        $this->actingAs($this->super)
            ->postJson('/api/admin/users', $this->payload('role@contoh.id') + ['platform_role' => 'owner'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['platform_role']);

        $this->assertSame(0, User::whereIn('email', ['pendek@contoh.id', 'beda@contoh.id', 'role@contoh.id'])->count());
    }

    public function test_mass_assignment_fields_in_payload_are_ignored(): void
    {
        $this->actingAs($this->super)
            ->postJson('/api/admin/users', $this->payload('massal@contoh.id') + [
                'status' => 'banned',
                'platform_role_id' => $this->roleId('super_admin'),
                'email_verified_at' => now()->toIso8601String(),
            ])
            ->assertCreated();

        $created = User::where('email', 'massal@contoh.id')->firstOrFail();
        $this->assertSame('active', $created->status);
        $this->assertNull($created->platform_role_id);
        $this->assertNull($created->email_verified_at);
    }

    public function test_index_abilities_come_from_server_not_from_the_viewer_row_on_the_page(): void
    {
        // 25 user lain: super admin terdorong ke halaman 2 (urut terbaru dulu).
        User::factory()->count(25)->create();

        $this->actingAs($this->super)
            ->getJson('/api/admin/users?page=1')
            ->assertOk()
            ->assertJsonPath('abilities.can_create_users', true)
            ->assertJsonPath('abilities.can_manage_roles', true);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/users?page=1')
            ->assertOk()
            ->assertJsonPath('abilities.can_create_users', false)
            ->assertJsonPath('abilities.can_manage_roles', false);
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $email): array
    {
        return [
            'name' => 'Pengguna Baru',
            'email' => $email,
            'password' => 'rahasia-awal-123',
            'password_confirmation' => 'rahasia-awal-123',
        ];
    }

    private function roleId(string $slug): int
    {
        return PlatformRole::where('slug', $slug)->value('id');
    }

    private function override(User $user, string $slug, string $effect): void
    {
        DB::table('user_platform_permissions')->insert([
            'user_id' => $user->id,
            'permission_id' => Permission::where('slug', $slug)->value('id'),
            'effect' => $effect,
            'granted_by' => $this->super->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
