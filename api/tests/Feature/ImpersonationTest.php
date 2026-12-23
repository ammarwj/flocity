<?php

namespace Tests\Feature;

use App\Http\Middleware\RejectImpersonation;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * "Masuk sebagai" (keputusan user 2026-12-23). Tiap test membandingkan dua
 * subjek: satu test satu subjek akan hijau walau gate, claim `imp`, atau
 * pencatat penyamar tidak pernah dijalankan.
 */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private PlatformRole $superRole;

    private PlatformRole $adminRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superRole = PlatformRole::factory()->create(['slug' => 'super_admin']);
        $this->adminRole = PlatformRole::factory()->create(['slug' => 'admin']);

        foreach (['users.view', 'users.impersonate'] as $slug) {
            $this->grantToRole($this->superRole, $slug);
        }

        // Role admin SENGAJA ikut diberi `users.impersonate` di lantainya:
        // yang diuji adalah bahwa izin saja tidak cukup tanpa role super
        // admin (pola UserPolicy::managePlatformRole).
        foreach (['users.view', 'users.impersonate'] as $slug) {
            $this->grantToRole($this->adminRole, $slug);
        }
    }

    private function grantToRole(PlatformRole $role, string $slug): void
    {
        $permission = Permission::firstOrCreate(['slug' => $slug], ['scope' => 'platform', 'description' => $slug]);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'platform',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Lihat docblock TokenRevocationTest::forgetAuthState(). Tambahannya:
     * payload Factory library menumpuk claim setiap token yang di-DECODE,
     * jadi sesudah satu request membawa token penyamaran, token yang
     * diterbitkan test berikutnya di proses yang sama ikut membawa `imp`.
     * Di production (PHP-FPM) tiap request mulai dengan Factory bersih.
     */
    private function forgetAuthState(): void
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        JWTAuth::factory()->emptyClaims();
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['platform_role_id' => $this->superRole->id]);
    }

    private function tokenFor(User $user): string
    {
        JWTAuth::factory()->emptyClaims();

        return JWTAuth::fromUser($user);
    }

    private function impersonate(User $actor, User $target): string
    {
        $token = $this->withToken($this->tokenFor($actor))
            ->postJson("/api/admin/users/{$target->ulid}/impersonate")
            ->assertOk()
            ->json('access_token');

        $this->forgetAuthState();

        return $token;
    }

    public function test_super_admin_can_impersonate_but_admin_with_the_same_permission_cannot(): void
    {
        $target = User::factory()->create();
        $admin = User::factory()->create(['platform_role_id' => $this->adminRole->id]);

        $this->withToken($this->tokenFor($this->superAdmin()))
            ->postJson("/api/admin/users/{$target->ulid}/impersonate")
            ->assertOk()
            ->assertJsonPath('user.id', $target->ulid)
            ->assertJsonStructure(['access_token', 'expires_in']);

        $this->forgetAuthState();

        $this->withToken($this->tokenFor($admin))
            ->postJson("/api/admin/users/{$target->ulid}/impersonate")
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya Super Admin yang dapat masuk sebagai pengguna lain.');
    }

    public function test_only_active_regular_accounts_can_be_impersonated(): void
    {
        $super = $this->superAdmin();
        $cases = [
            'akun biasa aktif' => [User::factory()->create(), null],
            'diri sendiri' => [$super, 'Tidak dapat masuk sebagai akun sendiri.'],
            'staf platform' => [
                User::factory()->create(['platform_role_id' => $this->adminRole->id]),
                'Akun staf platform tidak dapat dimasuki. Fitur ini hanya untuk akun pengguna biasa.',
            ],
            'super admin lain' => [
                User::factory()->create(['platform_role_id' => $this->superRole->id]),
                'Akun staf platform tidak dapat dimasuki. Fitur ini hanya untuk akun pengguna biasa.',
            ],
            'akun di-suspend' => [
                User::factory()->create(['status' => 'suspended']),
                'Akun ini tidak aktif, jadi tidak dapat dimasuki.',
            ],
        ];

        foreach ($cases as $label => [$target, $refusal]) {
            $this->forgetAuthState();
            $response = $this->withToken($this->tokenFor($super))
                ->postJson("/api/admin/users/{$target->ulid}/impersonate");

            if ($refusal === null) {
                $response->assertOk();
            } else {
                $response->assertForbidden()->assertJsonPath('message', $refusal);
            }
        }

        $this->assertSame(1, AuditLog::where('action', 'auth.impersonation.started')->count());
    }

    public function test_me_reports_the_impersonator_only_for_an_impersonation_token(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();

        $impToken = $this->impersonate($super, $target);

        $this->withToken($impToken)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $target->ulid)
            ->assertJsonPath('impersonator.name', $super->name)
            ->assertJsonPath('impersonator.email', $super->email);

        $this->forgetAuthState();

        $this->withToken($this->tokenFor($target))->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $target->ulid)
            ->assertJsonPath('impersonator', null);
    }

    /**
     * Pembandingnya aksi yang SAMA (`auth.logout`, aktornya pengguna itu)
     * dari token sendiri vs token penyamaran.
     */
    public function test_audit_log_records_the_impersonator_for_actions_taken_while_impersonating(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();

        $this->withToken($this->tokenFor($target))->postJson('/api/auth/logout')->assertOk();
        $this->forgetAuthState();

        $impToken = $this->impersonate($super, $target);
        $this->withToken($impToken)->postJson('/api/auth/logout')->assertOk();

        $logouts = AuditLog::where('action', 'auth.logout')->orderBy('id')->get();
        $this->assertCount(2, $logouts);
        $this->assertSame([$target->id, $target->id], $logouts->pluck('actor_id')->all());
        $this->assertNull($logouts[0]->impersonator_id);
        $this->assertSame($super->id, $logouts[1]->impersonator_id);

        $started = AuditLog::where('action', 'auth.impersonation.started')->sole();
        $this->assertSame($super->id, $started->actor_id);
        $this->assertSame($target->id, $started->subject_id);
    }

    public function test_stop_revokes_the_impersonation_token_and_refuses_a_regular_token(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();

        $this->withToken($this->tokenFor($target))->postJson('/api/auth/impersonation/stop')
            ->assertStatus(422);
        $this->forgetAuthState();

        $impToken = $this->impersonate($super, $target);

        $this->withToken($impToken)->postJson('/api/auth/impersonation/stop')->assertOk();
        $this->forgetAuthState();

        $this->withToken($impToken)->getJson('/api/auth/me')->assertUnauthorized();

        $stopped = AuditLog::where('action', 'auth.impersonation.stopped')->sole();
        $this->assertSame($super->id, $stopped->actor_id);
        $this->assertSame($target->id, $stopped->subject_id);
    }

    public function test_password_change_is_refused_while_impersonating_but_allowed_for_the_owner(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();
        $payload = [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ];

        $impToken = $this->impersonate($super, $target);
        $this->withToken($impToken)->putJson('/api/account/password', $payload)
            ->assertForbidden()
            ->assertJsonPath('message', RejectImpersonation::MESSAGE);
        $this->assertSame(0, (int) $target->fresh()->password_version);

        $this->forgetAuthState();

        $this->withToken($this->tokenFor($target))->putJson('/api/account/password', $payload)->assertOk();
        $this->assertSame(1, (int) $target->fresh()->password_version);
    }

    /**
     * Token penyamaran divalidasi ulang tiap request: sumbernya sama
     * (UserPolicy::impersonate), jadi perubahan pada penyamar ATAU target
     * mematikannya tanpa menunggu TTL.
     */
    public function test_impersonation_token_dies_when_the_impersonator_is_demoted_or_the_target_becomes_staff(): void
    {
        $target = User::factory()->create();

        $demoted = $this->superAdmin();
        $kept = $this->superAdmin();
        $tokenDemoted = $this->impersonate($demoted, $target);
        $tokenKept = $this->impersonate($kept, $target);

        $demoted->forceFill(['platform_role_id' => $this->adminRole->id])->save();

        $this->withToken($tokenDemoted)->getJson('/api/auth/me')->assertUnauthorized();
        $this->forgetAuthState();
        $this->withToken($tokenKept)->getJson('/api/auth/me')->assertOk();
        $this->forgetAuthState();

        $target->forceFill(['platform_role_id' => $this->adminRole->id])->save();

        $this->withToken($tokenKept)->getJson('/api/auth/me')->assertUnauthorized();
        $this->forgetAuthState();
        // Pembanding: token target sendiri tetap hidup, yang mati hanya penyamarannya.
        $this->withToken($this->tokenFor($target->fresh()))->getJson('/api/auth/me')->assertOk();
    }

    /**
     * Refresh tidak boleh mengubah sesi penyamaran jadi sesi biasa (banner
     * lenyap, audit berhenti mencatat penyamar), dan sebaliknya. Library
     * membawa claim lama lewat Factory yang men-decode token lama;
     * `jwt.persistent_claims` tidak berperan (dibuktikan dengan sabotase).
     * Akun ber-`password_version` > 0 memastikan `pwv` juga ikut.
     */
    public function test_refresh_keeps_the_impersonation_and_password_version_claims(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();
        $target->forceFill(['password_version' => 3])->save();

        $impToken = $this->impersonate($super, $target);
        $refreshed = $this->withToken($impToken)->postJson('/api/auth/refresh')->assertOk()->json('access_token');
        $this->forgetAuthState();

        $this->withToken($refreshed)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('impersonator.name', $super->name);

        $this->forgetAuthState();

        $own = $this->tokenFor($target->fresh());
        $ownRefreshed = $this->withToken($own)->postJson('/api/auth/refresh')->assertOk()->json('access_token');
        $this->forgetAuthState();

        $this->withToken($ownRefreshed)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('impersonator', null);
    }

    /**
     * `JWTAuth::claims()` menempel di singleton. Token berikutnya yang
     * diterbitkan proses yang sama tidak boleh ikut membawa `imp`.
     */
    public function test_impersonation_claim_does_not_stick_to_the_next_token_issued(): void
    {
        $super = $this->superAdmin();
        $target = User::factory()->create();
        $other = User::factory()->create();

        $this->withToken($this->tokenFor($super))
            ->postJson("/api/admin/users/{$target->ulid}/impersonate")
            ->assertOk();

        $loginToken = $this->postJson('/api/auth/login', ['email' => $other->email, 'password' => 'password'])
            ->assertOk()
            ->json('access_token');

        $this->assertNull(JWTAuth::setToken($loginToken)->getPayload()->get('imp'));
    }

    public function test_user_list_flags_who_the_caller_can_impersonate(): void
    {
        $regular = User::factory()->create();
        $staff = User::factory()->create(['platform_role_id' => $this->adminRole->id]);
        $admin = User::factory()->create(['platform_role_id' => $this->adminRole->id]);

        $list = fn (User $caller) => $this->withToken($this->tokenFor($caller))->getJson('/api/admin/users')->assertOk();

        $superList = $list($this->superAdmin());
        $asSuper = collect($superList->json('data'))->pluck('can_impersonate', 'id');
        $this->forgetAuthState();
        $adminList = $list($admin);
        $asAdmin = collect($adminList->json('data'))->pluck('can_impersonate', 'id');

        $this->assertTrue($superList->json('abilities.can_impersonate'));
        $this->assertFalse($adminList->json('abilities.can_impersonate'));

        $this->assertTrue($asSuper[$regular->ulid]);
        $this->assertFalse($asSuper[$staff->ulid]);
        $this->assertFalse($asAdmin[$regular->ulid]);
    }

    public function test_impersonate_permission_cannot_be_granted_per_member(): void
    {
        $admin = User::factory()->create(['platform_role_id' => $this->adminRole->id]);

        $this->expectException(InvalidArgumentException::class);

        app(PermissionOverrideService::class)->setPlatformPermission(
            $this->superAdmin(), $admin, 'users.impersonate', 'grant'
        );
    }
}
