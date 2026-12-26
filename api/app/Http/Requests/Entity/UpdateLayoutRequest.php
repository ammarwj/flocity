<?php

namespace App\Http\Requests\Entity;

use App\Models\Entity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Bentuk satu bagian profil publik (katalog, artikel). Wewenangnya di
 * `updateLayout()` pada Policy tiap bagian, bukan di sini.
 */
class UpdateLayoutRequest extends FormRequest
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
            'layout' => ['required', 'string', Rule::in(Entity::PROFILE_LAYOUTS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'layout.required' => 'Pilih tampilan di profil.',
            'layout.in' => 'Tampilan ini tidak dikenal.',
        ];
    }
}
