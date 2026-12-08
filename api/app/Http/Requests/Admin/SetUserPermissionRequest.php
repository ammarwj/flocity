<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SetUserPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Guard super-admin-only ada di PermissionOverrideService.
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
}
