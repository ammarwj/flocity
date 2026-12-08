<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * DELETE /api/entities/{ulid}/members/{memberUlid}/permissions. Guard
 * owner-only sesungguhnya di `PermissionOverrideService` — lihat
 * `SetEntityMemberPermissionRequest`.
 */
class ClearEntityMemberPermissionRequest extends FormRequest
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
        ];
    }
}
