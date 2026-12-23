<?php

namespace App\Http\Requests\Account;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Kata sandi PERTAMA untuk akun yang dibuat dari undangan: lewat tautan
 * email (`POST /api/invitation-links/{token}/complete`) atau sesudah masuk
 * dengan kata sandi awal (`POST /api/account/initial-password`).
 *
 * Tanpa `current_password`: pemanggilnya sudah membuktikan diri dengan
 * tautan atau dengan kata sandi awal. Kata sandi awal itu sendiri ditolak
 * sebagai kata sandi baru, karena nilainya diketahui setiap akun undangan.
 */
class SetInitialPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $default = config('invitations.default_password');
                    if (is_string($default) && $default !== '' && hash_equals($default, (string) $value)) {
                        $fail('Kata sandi baru tidak boleh sama dengan kata sandi awal.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ];
    }
}
