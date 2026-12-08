<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserPlatformRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: UserPolicy::managePlatformRole(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // null untuk mencabut jadi user biasa.
            'platform_role' => ['nullable', 'string', Rule::in(['super_admin', 'admin'])],
        ];
    }
}
