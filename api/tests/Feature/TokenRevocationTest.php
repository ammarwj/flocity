<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan: token SEBELUM logout/refresh vs token SESUDAHNYA pada
 * `GET /api/auth/me` — satu 200, satu 401. Assert "logout membalas 200"
 * saja akan hijau walau tokennya tidak pernah masuk blacklist, dan itu
 * persis bug yang terbukti lewat HTTP nyata 2026-12-09:
 * `JWTAuth::invalidate()` tanpa token yang di-parse lebih dulu melempar
 * `JWTException("A token is required")`, yang ditelan `catch` di
 * `AuthController::logout()` — logout membalas 200 tanpa mencabut apa
 * pun, dan token curian tetap sah sampai TTL habis.
 *
 * `/api/auth/refresh` punya cacat yang sama (401 untuk token yang sah).
 * Dua test di sini adalah satu-satunya yang bisa memerahkan keduanya.
 */
class TokenRevocationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Guard `api` menyimpan user yang sudah di-resolve di instance
     * aplikasi yang sama, jadi permintaan BERIKUTNYA di dalam satu test
     * akan memakai hasil autentikasi lama dan membalas 200 walau
     * tokennya sudah di-blacklist — itu artefak test runner, bukan
     * perilaku production (di sana tiap request proses baru). Instance
     * `tymon.jwt` juga dilupakan: ia menahan token yang sudah di-set
     * panggilan sebelumnya, jadi tanpa ini token BARU hasil refresh
     * ditolak karena yang diperiksa masih token lama. Dipanggil
     * sebelum setiap assert "token sudah mati" supaya yang diuji benar-
     * benar jalur autentikasi, bukan cache guard.
     */
    private function forgetAuthState(): void
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
    }

    private function login(User $user): string
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        return $response->json('access_token');
    }

    public function test_token_is_dead_after_logout(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = $this->login($user);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk();

        // Pembandingnya: token YANG SAMA, sesudah logout.
        $this->forgetAuthState();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_refresh_issues_new_token_and_kills_the_old_one(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = $this->login($user);

        $newToken = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/refresh')
            ->assertOk()
            ->json('access_token');

        $this->assertNotSame($token, $newToken);

        $this->forgetAuthState();

        $this->withHeader('Authorization', "Bearer {$newToken}")
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->forgetAuthState();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
