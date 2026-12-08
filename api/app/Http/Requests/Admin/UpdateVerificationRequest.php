<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: EntityVerificationPolicy, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Nilai asli dari CHECK constraint `entity_verifications.status` (ERD §3).
            'decision' => ['required', 'string', 'in:verified,rejected,suspended,pending'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
