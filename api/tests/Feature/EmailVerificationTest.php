<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Pasangan: signed URL verifikasi yang valid vs yang hash-nya tidak
 * cocok dengan email user (dipalsukan) — satu berhasil memverifikasi,
 * satu ditolak 403. Mekanisme signed URL bawaan Laravel (CLAUDE.md
 * "Jangan bangun dari nol"), bukan token buatan sendiri.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_signed_link_verifies_email_but_forged_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $validUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $this->postJson($validUrl)->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);

        $otherUser = User::factory()->unverified()->create();
        $forgedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $otherUser->id, 'hash' => sha1('bukan-email-user-ini@example.com')]
        );

        $this->postJson($forgedUrl)->assertForbidden();
        $this->assertNull($otherUser->refresh()->email_verified_at);
    }
}
