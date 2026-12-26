<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * PUT /api/account/password dan pencabutan sesi lewat `password_version`.
 *
 * Setiap test membandingkan dua token: yang harus mati dengan yang harus
 * hidup. Test "token lama ditolak" saja akan hijau walau guard menolak
 * SEMUA token, dan test "token baru diterima" saja akan hijau walau
 * guard tidak pernah membaca claim `pwv`.
 */
class AccountPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('account-password');
    }

    /**
     * Guard dan JWT di-cache di container selama satu test. Tanpa ini
     * request kedua memakai user hasil request pertama, dan yang diuji
     * adalah cache, bukan token.
     */
    private function forgetAuthState(): void
    {
        app('auth')->forgetGuards();

        // `manager` dan `payload.factory` menyimpan custom claim dari
        // `fromUser` terakhir. Tanpa melupakannya, token yang diterbitkan
        // berikutnya bisa mewarisi `pwv` dari request sebelumnya dalam
        // proses yang sama. Di production tiap request adalah proses baru.
        foreach (['tymon.jwt', 'tymon.jwt.auth', 'tymon.jwt.manager', 'tymon.jwt.payload.factory'] as $id) {
            app()->forgetInstance($id);
            Facade::clearResolvedInstance($id);
        }
    }

    private function login(User $user, string $password = 'password'): string
    {
        $this->forgetAuthState();

        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertOk()->json('access_token');

        $this->forgetAuthState();

        return $token;
    }

    private function me(string $token): TestResponse
    {
        $this->forgetAuthState();
        $response = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/auth/me');
        $this->forgetAuthState();

        return $response;
    }

    private function changePassword(string $token, array $payload): TestResponse
    {
        $this->forgetAuthState();
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/account/password', $payload);
        $this->forgetAuthState();

        return $response;
    }

    public function test_changing_password_revokes_other_devices_but_keeps_the_new_token_alive(): void
    {
        $user = User::factory()->create();
        $laptop = $this->login($user);
        $phone = $this->login($user);

        $newToken = $this->changePassword($laptop, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertOk()->json('access_token');

        $this->assertNotEmpty($newToken);

        $this->me($phone)->assertUnauthorized();
        $this->me($laptop)->assertUnauthorized();
        $this->me($newToken)->assertOk()->assertJsonPath('user.email', $user->email);
    }

    public function test_revocation_is_scoped_to_the_account_that_changed_its_password(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceLaptop = $this->login($alice);
        $alicePhone = $this->login($alice);
        $bobToken = $this->login($bob);

        $this->changePassword($aliceLaptop, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertOk();

        // `alicePhone` tidak pernah di-blacklist; yang mematikannya hanya
        // `password_version`. Bob ber-versi sama (0) dan tidak tersentuh.
        $this->me($alicePhone)->assertUnauthorized();
        $this->me($bobToken)->assertOk();
    }

    public function test_wrong_current_password_changes_nothing_and_keeps_sessions(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);
        $other = $this->login($user);

        $this->changePassword($token, [
            'current_password' => 'bukan-sandinya',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password' => 'Kata sandi saat ini salah.']);

        $user->refresh();
        $this->assertTrue(Hash::check('password', $user->password_hash));
        $this->assertSame(0, $user->password_version);
        $this->me($other)->assertOk();
    }

    public function test_login_uses_new_password_and_rejects_the_old_one(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->changePassword($token, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertOk();

        $this->forgetAuthState();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertUnauthorized();
        $this->login($user, 'sandi-baru-123');
    }

    public function test_old_token_cannot_be_refreshed_into_a_live_one(): void
    {
        $user = User::factory()->create();
        $laptop = $this->login($user);
        $phone = $this->login($user);

        $newToken = $this->changePassword($laptop, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->json('access_token');

        $this->forgetAuthState();
        $this->withHeader('Authorization', "Bearer {$phone}")->postJson('/api/auth/refresh')
            ->assertUnauthorized();

        // Pembanding: token baru bisa di-refresh, dan hasilnya tetap
        // membawa `pwv` yang benar. Paket JWT versi sekarang membawa semua
        // claim lama saat refresh; kalau upgrade mengubah itu, baris di
        // bawah yang merah.
        $this->forgetAuthState();
        $refreshed = $this->withHeader('Authorization', "Bearer {$newToken}")->postJson('/api/auth/refresh')
            ->assertOk()->json('access_token');

        $this->me($refreshed)->assertOk();
    }

    public function test_password_reset_by_email_also_revokes_sessions(): void
    {
        $user = User::factory()->create();
        $before = $this->login($user);

        $resetToken = Password::createToken($user);

        $this->forgetAuthState();
        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertOk();

        $this->me($before)->assertUnauthorized();
        $this->me($this->login($user, 'sandi-baru-123'))->assertOk();
    }

    /**
     * Token yang terbit sebelum kolom `password_version` ada tidak punya
     * claim `pwv`. Ia harus tetap diterima selama user belum mengganti
     * sandi (deploy tidak me-logout siapa pun), dan ditolak sesudahnya.
     */
    public function test_token_without_pwv_claim_lives_until_the_first_password_change(): void
    {
        $user = User::factory()->create();
        $legacy = JWTAuth::customClaims(['pwv' => null])->fromUser($user);

        $this->me($legacy)->assertOk();

        $user->increment('password_version');

        $this->me($legacy)->assertUnauthorized();
    }

    public function test_validation_rules(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->changePassword($token, [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->changePassword($token, [
            'current_password' => 'password',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->changePassword($token, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-lain-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password_confirmation')->assertJsonMissingValidationErrors('password');

        $this->assertSame(0, $user->refresh()->password_version);
        $this->me($token)->assertOk();
    }

    public function test_anonymous_request_is_rejected(): void
    {
        $this->putJson('/api/account/password', [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertUnauthorized();
    }

    public function test_change_is_audited_with_actor(): void
    {
        $user = User::factory()->create();
        $token = $this->login($user);

        $this->changePassword($token, [
            'current_password' => 'password',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->id,
            'action' => 'auth.password_changed',
            'subject_id' => $user->id,
        ]);
    }

    /**
     * Limiter dikunci per akun: akun A yang menebak sandi sampai 429
     * tidak mengunci akun B, walau keduanya datang dari IP yang sama
     * (di production API bisa hanya melihat IP proses Next).
     */
    public function test_rate_limit_is_per_account_not_global(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceToken = $this->login($alice);
        $bobToken = $this->login($bob);

        $wrong = [
            'current_password' => 'salah',
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->changePassword($aliceToken, $wrong)->assertUnprocessable();
        }

        $this->changePassword($aliceToken, $wrong)->assertTooManyRequests();
        $this->changePassword($bobToken, $wrong)->assertUnprocessable();
    }
}
