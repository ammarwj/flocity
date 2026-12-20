<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Verifikasi email: tautan di email → halaman web `/verifikasi-email` →
 * web POST ke `/api/auth/email/verify/{id}/{hash}?expires&signature`.
 * Signed URL bawaan Laravel (CLAUDE.md "Jangan bangun dari nol"),
 * versi RELATIF — lihat `AppServiceProvider::verifyEmailUrl()`.
 *
 * Setiap test membandingkan: tautan sah vs dipalsukan, host sama vs host
 * berbeda, tanda tangan relatif vs absolut.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** Path API yang disusun web dari query tautan email — cermin `web/app/api/auth/verify-email/route.ts`. */
    private function apiPathFromMailUrl(string $mailUrl): string
    {
        parse_str((string) parse_url($mailUrl, PHP_URL_QUERY), $q);

        return "/api/auth/email/verify/{$q['id']}/{$q['hash']}?".http_build_query([
            'expires' => $q['expires'],
            'signature' => $q['signature'],
        ]);
    }

    private function mailUrlFor(User $user): string
    {
        return (new VerifyEmail)->toMail($user)->viewData['action']['url'];
    }

    public function test_mail_link_points_to_the_web_page_not_the_post_only_api_route(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->mailUrlFor($user);

        $this->assertStringStartsWith(rtrim(config('app.frontend_url'), '/').'/verifikasi-email?', $url);
        $this->assertStringNotContainsString('/api/', $url);

        // Pembanding: GET langsung ke route API — bentuk tautan lama —
        // memang tidak bisa memverifikasi apa pun.
        $this->get($this->apiPathFromMailUrl($url))->assertStatus(405);
        $this->assertNull($user->refresh()->email_verified_at);
    }

    public function test_mail_link_verifies_but_forged_hash_and_tampered_signature_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $this->postJson($this->apiPathFromMailUrl($this->mailUrlFor($user)))->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);

        $other = User::factory()->unverified()->create();
        $forged = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $other->id, 'hash' => sha1('bukan-email-user-ini@example.com')],
            absolute: false,
        );
        $this->postJson($forged)->assertForbidden();

        $valid = $this->apiPathFromMailUrl($this->mailUrlFor($other));
        $tampered = preg_replace_callback(
            '/signature=([0-9a-f])/',
            fn ($m) => 'signature='.($m[1] === 'a' ? 'b' : 'a'),
            $valid,
            1,
        );
        $this->assertNotSame($valid, $tampered);
        $this->postJson($tampered)->assertForbidden();

        $this->assertNull($other->refresh()->email_verified_at);
    }

    public function test_expired_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $path = $this->apiPathFromMailUrl($this->mailUrlFor($user));

        $this->travel((int) config('auth.verification.expire', 60) + 1)->minutes();

        $this->postJson($path)->assertForbidden();
        $this->assertNull($user->refresh()->email_verified_at);
    }

    /**
     * Kasus nginx: Laravel di balik proxy bisa melihat skema/host yang
     * berbeda dari `APP_URL`. Tanda tangan relatif tetap sah; tanda tangan
     * absolut (bentuk lama) tidak diterima lagi.
     */
    public function test_relative_signature_survives_a_different_scheme_and_host(): void
    {
        $user = User::factory()->unverified()->create();
        $path = $this->apiPathFromMailUrl($this->mailUrlFor($user));

        $this->postJson('https://proxy-lain.test'.$path)->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);

        $other = User::factory()->unverified()->create();
        $absolute = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $other->id, 'hash' => sha1($other->getEmailForVerification())],
        );
        $this->postJson($absolute)->assertForbidden();
        $this->assertNull($other->refresh()->email_verified_at);
    }
}
