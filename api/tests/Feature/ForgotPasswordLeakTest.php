<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan: forgot-password untuk email yang ada vs tidak ada di
 * sistem — response wajib byte-identical (anti user enumeration, sama
 * alasan dengan login).
 */
class ForgotPasswordLeakTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_response_is_identical_for_existing_and_nonexistent_email(): void
    {
        $user = User::factory()->create();

        $existing = $this->postJson('/api/auth/password/forgot', ['email' => $user->email]);
        $nonexistent = $this->postJson('/api/auth/password/forgot', [
            'email' => 'tidak-ada-'.uniqid().'@example.com',
        ]);

        $existing->assertOk();
        $nonexistent->assertOk();

        $this->assertSame($existing->getContent(), $nonexistent->getContent());
    }
}
