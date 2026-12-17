<?php

namespace App\Http\Requests\Form;

use App\Rules\NoNulByte;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ubah formulir. Slug TIDAK pernah berubah (URL formulir yang sudah
 * ditanam di profil/dibagikan harus tetap hidup), jadi tidak diterima.
 */
class UpdateFormRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:120', new NoNulByte],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000', new NoNulByte],
            'success_message' => ['sometimes', 'nullable', 'string', 'max:500', new NoNulByte],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
