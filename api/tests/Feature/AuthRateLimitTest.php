<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan: request ke-N lolos (belum kena limit) vs request ke-(N+1)
 * kena 429. `throttle:5,1` di routes/api.php untuk /login — lihat
 * laporan untuk alasan angkanya.
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_sixth_login_attempt_within_a_minute_is_throttled(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $response = $this->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'password-salah',
            ]);

            // Lima percobaan pertama lolos limiter (ditolak 401 karena
            // password salah, bukan karena throttle).
            $response->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password-salah',
        ])->assertStatus(429);
    }
}
