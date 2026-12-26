<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * POST /api/admin/users. Aturan nama/email/sandi sama dengan
 * `RegisterRequest`: akun buatan admin tidak boleh lebih lemah dari akun
 * yang mendaftar sendiri.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: UserPolicy::create() + managePlatformRole(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // CITEXT (ERD §2): unique di database sudah case-insensitive.
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'password_confirmation' => ['required', 'same:password'],
            // null / tidak dikirim = akun biasa (pengelola entitas).
            'platform_role' => ['nullable', 'string', Rule::in(['super_admin', 'admin'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
            'password' => 'kata sandi',
            'platform_role' => 'role platform',
        ];
    }
}
