<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * PUT /api/account/profile. Pembanding utama: dua akun, hanya pemilik
 * token yang berubah; dan `email` yang menumpang di payload tidak
 * pernah tertulis (email belum bisa diganti, keputusan user 2026-12-20).
 */
class AccountProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_of_the_token_can_rename_and_other_accounts_are_untouched(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Lama']);
        $bob = User::factory()->create(['name' => 'Bob Tetap']);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($alice))
            ->putJson('/api/account/profile', ['name' => '  Alice Baru  '])
            ->assertOk()
            ->assertJsonPath('user.name', 'Alice Baru');

        $this->assertSame('Alice Baru', $alice->refresh()->name);
        $this->assertSame('Bob Tetap', $bob->refresh()->name);
    }

    public function test_email_and_internal_fields_in_payload_are_ignored(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->putJson('/api/account/profile', [
                'name' => 'Nama Baru',
                'email' => 'penyerang@example.com',
                'platform_role_id' => 1,
                'password_version' => 99,
                'status' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', $originalEmail);

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertNull($user->platform_role_id);
        $this->assertSame(0, $user->password_version);
    }

    public function test_blank_name_is_rejected_with_field_error(): void
    {
        $user = User::factory()->create(['name' => 'Tetap']);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->putJson('/api/account/profile', ['name' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Nama wajib diisi.']);

        $this->assertSame('Tetap', $user->refresh()->name);
    }

    public function test_anonymous_request_is_rejected(): void
    {
        $this->putJson('/api/account/profile', ['name' => 'Siapa'])->assertUnauthorized();
    }

    public function test_renaming_does_not_revoke_sessions(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/account/profile', ['name' => 'Nama Baru'])
            ->assertOk();

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.name', 'Nama Baru');
    }
}
