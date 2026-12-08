<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sengaja TIDAK memakai `exists:users,email` — aturan validasi yang
 * menolak email tak terdaftar sebelum sampai ke controller membocorkan
 * keanggotaan email lewat bentuk pesan 422 yang berbeda dari password
 * salah. Perbedaan "tidak terdaftar" vs "password salah" hanya boleh
 * diputuskan di `AuthController::login()`, dan hasilnya byte-identical.
 */
class LoginRequest extends FormRequest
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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
