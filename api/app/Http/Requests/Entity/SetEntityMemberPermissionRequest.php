<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/entities/{ulid}/members/{memberUlid}/permissions (docs/api-
 * contract.md §6: "owner saja"). Guard owner-only yang SESUNGGUHNYA
 * ada di `PermissionOverrideService::setEntityPermission()`, bukan di
 * sini — controller hanya menangkap exception-nya (pola yang sama
 * dengan `Admin\UserController::setPermission()` yang sudah ada).
 */
class SetEntityMemberPermissionRequest extends FormRequest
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
            'permission' => ['required', 'string'],
            'effect' => ['required', 'string', 'in:grant,deny'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'permission.required' => 'Permission wajib diisi.',
            'effect.in' => "Effect harus 'grant' atau 'deny'.",
        ];
    }
}
