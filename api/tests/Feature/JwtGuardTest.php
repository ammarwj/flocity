<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Pasangan: token JWT valid vs token kedaluwarsa/dipalsukan pada route
 * terproteksi (`GET /api/auth/me`) — satu 200, satu 401. Test token
 * valid saja akan hijau walau guard tidak pernah benar-benar memvalidasi
 * tanda tangan/masa berlaku.
 */
class JwtGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_token_is_accepted(): void
    {
        $user = User::factory()->create();
        $validToken = JWTAuth::fromUser($user);

        $this->withHeader('Authorization', "Bearer {$validToken}")
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_tampered_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $validToken = JWTAuth::fromUser($user);

        // Potong beberapa karakter terakhir dari signature -> tanda tangan tidak valid.
        $tamperedToken = substr($validToken, 0, -5).'xxxxx';

        $this->withHeader('Authorization', "Bearer {$tamperedToken}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        // Lompat waktu melewati TTL (config('jwt.ttl') menit) -> token
        // yang tadinya valid sekarang kedaluwarsa.
        Carbon::setTestNow(now()->addMinutes((int) config('jwt.ttl') + 5));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        Carbon::setTestNow();
    }
}
