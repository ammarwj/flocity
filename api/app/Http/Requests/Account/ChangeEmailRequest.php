<?php

namespace App\Http\Requests\Account;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Kata sandi diminta karena email adalah jalan memulihkan akun: tanpa itu,
 * siapa pun yang memegang sesi terbuka bisa memindahkannya ke alamatnya.
 */
class ChangeEmailRequest extends FormRequest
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
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var User $user */
                    $user = $this->user();
                    if (Str::lower((string) $value) === Str::lower($user->email)) {
                        $fail('Email ini sama dengan yang sekarang.');
                    }
                },
                'unique:users,email',
            ],
            'current_password' => ['required', 'string', 'current_password:api'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['current_password.required' => 'Kata sandi wajib diisi.'];
    }
}
