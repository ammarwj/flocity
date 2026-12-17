<?php

namespace App\Http\Requests\Form;

use App\Rules\NoNulByte;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah formulir. Otorisasi (`entity.forms.manage`) di controller lewat
 * Policy. SENGAJA tidak menerima `slug` (dibuat sekali oleh service) dan
 * `entity_id` (selalu dari route yang sudah diotorisasi).
 *
 * Setiap kolom teks punya batas panjang — formulir ikut ke response
 * PUBLIK anonim, dan audit Tahap 2 menemukan `description` tanpa batas
 * di sana.
 */
class StoreFormRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120', new NoNulByte],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000', new NoNulByte],
            'success_message' => ['sometimes', 'nullable', 'string', 'max:500', new NoNulByte],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama formulir wajib diisi.',
            'name.max' => 'Nama formulir terlalu panjang (maksimal 120 karakter).',
            'description.max' => 'Deskripsi terlalu panjang (maksimal 1.000 karakter).',
            'success_message.max' => 'Pesan sukses terlalu panjang (maksimal 500 karakter).',
        ];
    }
}
