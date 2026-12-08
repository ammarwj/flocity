<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pasangan wajib (tugas JWT bearer, poin 5 KRITIS): login dengan email
 * benar + password benar vs email benar + password salah vs email
 * tidak terdaftar sama sekali. Dua jalur gagal WAJIB status code sama
 * dan body byte-identical — membedakannya berarti membocorkan
 * keanggotaan email (user enumeration). Test sukses saja tidak menguji
 * apa pun soal kebocoran ini, makanya tiga kasus dibandingkan di sini.
 */
class LoginCredentialsLeakTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_credentials_log_in(): void
    {
        $user = User::factory()->create(['password_hash' => Hash::make('rahasia123')]);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'rahasia123',
        ])->assertOk()->assertJsonStructure(['access_token']);
    }

    public function test_wrong_password_and_unregistered_email_return_byte_identical_response(): void
    {
        $user = User::factory()->create(['password_hash' => Hash::make('rahasia123')]);

        $wrongPasswordResponse = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password-salah',
        ]);

        $unregisteredEmailResponse = $this->postJson('/api/auth/login', [
            'email' => 'tidak-terdaftar-'.uniqid().'@example.com',
            'password' => 'apa-saja',
        ]);

        $wrongPasswordResponse->assertStatus(401);
        $unregisteredEmailResponse->assertStatus(401);

        $this->assertSame(
            $wrongPasswordResponse->getContent(),
            $unregisteredEmailResponse->getContent(),
            'Body respons password salah dan email tidak terdaftar harus byte-identical.'
        );
    }
}
