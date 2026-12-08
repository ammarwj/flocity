<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEntityStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: EntityPolicy::manageStatus(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Nilai asli dari CHECK constraint `entities.status` (ERD §3).
            'status' => ['required', 'string', 'in:draft,published,unpublished,suspended'],
        ];
    }
}
