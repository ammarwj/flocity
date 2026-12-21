<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Hanya `name`. Email sengaja tidak bisa diubah (keputusan user
 * 2026-12-20): mengganti email butuh verifikasi alamat baru dan
 * pemberitahuan ke alamat lama, dan itu belum dibangun. Field `email`
 * yang menumpang di payload diabaikan, bukan ditolak, karena controller
 * hanya membaca `validated()`.
 */
class UpdateProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama paling banyak 255 karakter.',
        ];
    }
}
