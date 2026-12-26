<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Kunci terjemahan yang hilang jatuh ke bahasa Inggris tanpa error, jadi
 * kelengkapannya dibandingkan dengan berkas bawaan Laravel yang terpasang:
 * naik versi yang menambah aturan baru memerahkan test ini.
 */
class IndonesianValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_framework_message_has_an_indonesian_version(): void
    {
        $english = Arr::dot(Arr::except(
            require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'),
            ['custom', 'attributes'],
        ));
        $indonesian = Arr::dot(require lang_path('id/validation.php'));

        $this->assertNotEmpty($english);
        $this->assertSame([], array_keys(array_diff_key($english, $indonesian)));
        // Sama persis berarti disalin, bukan diterjemahkan.
        $this->assertSame([], array_keys(array_intersect_assoc($english, $indonesian)));
    }

    public function test_mismatched_password_is_reported_on_the_repeat_field(): void
    {
        $payload = ['name' => 'Ina', 'email' => 'ina@contoh.id', 'password' => 'sandi-panjang-1'];

        $this->postJson('/api/auth/register', $payload + ['password_confirmation' => 'sandi-panjang-2'])
            ->assertUnprocessable()
            ->assertJsonMissingValidationErrors('password')
            ->assertJsonPath('errors.password_confirmation.0', 'Kata sandi tidak sama.');
        $this->assertSame(0, User::where('email', 'ina@contoh.id')->count());

        // Tanpa ulangan sama sekali juga tidak boleh lolos.
        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password_confirmation');

        // Pembanding: kata sandi yang sama diterima.
        $this->postJson('/api/auth/register', $payload + ['password_confirmation' => 'sandi-panjang-1'])
            ->assertCreated();
    }

    public function test_reset_password_requires_a_matching_repeat(): void
    {
        $payload = ['token' => 'x', 'email' => 'ina@contoh.id', 'password' => 'sandi-panjang-1'];
        $url = '/api/auth/password/reset';

        $this->postJson($url, $payload + ['password_confirmation' => 'beda-sekali-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('password_confirmation');

        $this->postJson($url, $payload + ['password_confirmation' => 'sandi-panjang-1'])
            ->assertUnprocessable()->assertJsonMissingValidationErrors('password_confirmation');
    }

    public function test_messages_and_summary_are_indonesian(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'bukan-email', 'password' => 'abc', 'password_confirmation' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama wajib diisi.')
            ->assertJsonPath('errors.password.0', 'Kata sandi minimal 8 karakter.')
            ->assertJsonPath('message', 'Nama wajib diisi. (dan 2 kesalahan lain)');
    }
}
