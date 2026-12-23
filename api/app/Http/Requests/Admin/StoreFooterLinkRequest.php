<?php

namespace App\Http\Requests\Admin;

use App\Models\FooterLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Satu tautan footer. Aturan `value` bergantung pada `type`, karena web
 * membentuk tautannya dari pasangan itu: akun sosial dan tautan lain
 * wajib URL https, nomor hanya angka, email harus email. Nilai yang lolos
 * di sini tapi tidak bisa dijadikan tautan akan tampil sebagai teks mati
 * di footer setiap halaman.
 *
 * `UpdateFooterLinkRequest` memakai aturan yang sama: form admin selalu
 * mengirim seluruh isian, jadi PUT di sini berarti ganti utuh.
 */
class StoreFooterLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: footer_links.manage, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->input('type');

        $value = match (true) {
            in_array($type, FooterLink::SOCIAL_TYPES, true), $type === 'link' => ['url:https'],
            in_array($type, FooterLink::NUMBER_TYPES, true) => ['regex:/^\+?[0-9][0-9 \-]{6,19}$/'],
            $type === 'email' => ['email:rfc'],
            default => [],
        };

        return [
            'type' => ['required', 'string', Rule::in(FooterLink::TYPES)],
            'value' => ['required', 'string', 'max:255', ...$value],
            // Tautan bebas tidak punya nama bawaan, jadi labelnya wajib:
            // tanpa itu footer hanya bisa menampilkan URL mentah.
            'label' => [$type === 'link' ? 'required' : 'nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'Jenis tautan tidak dikenal.',
            'value.required' => 'Isian ini wajib diisi.',
            'value.url' => 'Tulis alamat lengkap yang diawali https://',
            'value.regex' => 'Tulis nomor dengan angka saja, boleh diawali +62.',
            'value.email' => 'Alamat email tidak valid.',
            'label.required' => 'Nama tautan wajib diisi untuk tautan lain.',
        ];
    }
}
