<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /api/entities/{ulid}. Otorisasi sesungguhnya `EntityPolicy::update()`
 * (`entity.profile.manage`) — dicek di controller via `$this->authorize()`,
 * bukan di sini (gate butuh Entity dari route model binding).
 *
 * TIDAK ada input `slug` langsung. PRD §6.9/§14 + CLAUDE.md invarian
 * "slug profil stabil": slug diturunkan OTOMATIS dari `name` baru lewat
 * `EntitySlugService`, bukan field yang klien kirim manual — kalau
 * klien boleh menulis slug sembarangan, dua entitas bisa berebut slug
 * tanpa lewat jalur arsip `entity_slugs` yang menjaga redirect QR Code.
 */
class UpdateEntityRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', 'string', Rule::exists('categories', 'slug')->where('is_active', true)],
            'extra_categories' => ['sometimes', 'array', 'max:50'],
            'extra_categories.*' => ['string', 'distinct', Rule::exists('categories', 'slug')->where('is_active', true)],
            'short_description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.string' => 'Nama entitas tidak valid.',
            'category.exists' => 'Kategori tidak dikenal atau sudah tidak aktif.',
            'extra_categories.*.exists' => 'Kategori tidak dikenal atau sudah tidak aktif.',
            'short_description.max' => 'Deskripsi singkat maksimal 500 karakter.',
        ];
    }
}
