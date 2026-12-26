<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Publikasi ditahan sampai email dikonfirmasi, dan email salah ketik bisa dibetulkan. */
class UnverifiedEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, CategorySeeder::class, FeatureSeeder::class, PlanSeeder::class]);
        Notification::fake();
    }

    private function draftOf(User $user): Entity
    {
        $ulid = $this->actingAs($user, 'api')->postJson('/api/entities', [
            'name' => 'Warung Uji '.$user->id,
            'category' => Category::query()->firstOrFail()->slug,
            'agree_terms' => true,
        ])->assertCreated()->json('data.id');

        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    private function changeEmail(User $user, array $payload): TestResponse
    {
        return $this->actingAs($user, 'api')->putJson('/api/account/email', $payload);
    }

    public function test_only_a_verified_account_can_publish(): void
    {
        $unverified = User::factory()->unverified()->create();
        $verified = User::factory()->create();
        // Membuat draf tetap boleh untuk keduanya.
        $held = $this->draftOf($unverified);
        $free = $this->draftOf($verified);

        $this->actingAs($unverified, 'api')->postJson("/api/entities/{$held->ulid}/publish")
            ->assertForbidden()->assertJsonPath('code', 'email_verification_required');
        $this->assertSame('draft', $held->fresh()->status);

        $this->actingAs($verified, 'api')->postJson("/api/entities/{$free->ulid}/publish")->assertOk();
        $this->assertSame('published', $free->fresh()->status);

        // Sesudah dikonfirmasi, akun yang sama bisa.
        $unverified->markEmailAsVerified();
        $this->actingAs($unverified->fresh(), 'api')->postJson("/api/entities/{$held->ulid}/publish")->assertOk();
    }

    public function test_outsider_gets_the_plain_refusal_not_the_email_hint(): void
    {
        $entity = $this->draftOf(User::factory()->create());

        $this->actingAs(User::factory()->unverified()->create(), 'api')
            ->postJson("/api/entities/{$entity->ulid}/publish")
            ->assertForbidden()->assertJsonMissingPath('code');
    }

    public function test_published_profile_of_unverified_owner_stays_up_and_editable(): void
    {
        $user = User::factory()->unverified()->create();
        $entity = $this->draftOf($user);
        $entity->update(['status' => 'published', 'published_at' => now()]);

        $this->actingAs($user, 'api')->putJson("/api/entities/{$entity->ulid}", ['name' => 'Nama Baru'])->assertOk();
        $this->assertSame('published', $entity->fresh()->status);
    }

    public function test_unverified_account_can_fix_its_email_but_verified_cannot(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'salah@contoh.id']);
        $oldUrl = (new VerifyEmail)->toMail($user)->viewData['action']['url'];

        $this->changeEmail($user, ['email' => 'benar@contoh.id', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.email', 'benar@contoh.id')
            ->assertJsonPath('user.email_verified', false);
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.email_changed', 'actor_id' => $user->id]);

        // Tautan alamat lama tidak boleh mengonfirmasi alamat baru.
        $verify = function (string $url): TestResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return $this->postJson("/api/auth/email/verify/{$q['id']}/{$q['hash']}?".http_build_query([
                'expires' => $q['expires'], 'signature' => $q['signature'],
            ]));
        };
        $verify($oldUrl)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $verify((new VerifyEmail)->toMail($user->fresh())->viewData['action']['url'])->assertOk();

        $this->changeEmail($user->fresh(), ['email' => 'lagi@contoh.id', 'current_password' => 'password'])
            ->assertConflict();
        $this->assertSame('benar@contoh.id', $user->fresh()->email);
    }

    public function test_change_email_requires_password_and_a_free_new_address(): void
    {
        User::factory()->create(['email' => 'dipakai@contoh.id']);
        $user = User::factory()->unverified()->create(['email' => 'lama@contoh.id']);

        $this->changeEmail($user, ['email' => 'baru@contoh.id', 'current_password' => 'bukan-ini'])
            ->assertJsonValidationErrors('current_password')->assertJsonMissingValidationErrors('email');
        $this->changeEmail($user, ['email' => 'Dipakai@contoh.id', 'current_password' => 'password'])
            ->assertJsonValidationErrors('email')->assertJsonMissingValidationErrors('current_password');
        $this->changeEmail($user, ['email' => 'LAMA@contoh.id', 'current_password' => 'password'])
            ->assertJsonPath('errors.email.0', 'Email ini sama dengan yang sekarang.');

        $this->assertSame('lama@contoh.id', $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_anonymous_cannot_change_email(): void
    {
        $this->putJson('/api/account/email', ['email' => 'a@contoh.id', 'current_password' => 'password'])->assertUnauthorized();
    }
}
