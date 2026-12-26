<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            // `email` adalah CITEXT (ERD §2) — unique di database sudah
            // case-insensitive, validasi di sini tidak perlu menirunya.
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            // Bukan `confirmed`: aturan itu menaruh pesannya di isian pertama,
            // padahal yang harus dibetulkan isian "Ulangi kata sandi".
            'password_confirmation' => ['required', 'same:password'],
        ];
    }
}
