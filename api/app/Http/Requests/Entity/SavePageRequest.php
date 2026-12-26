<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;
use Stevebauman\Purify\Facades\Purify;

/**
 * POST /api/entities/{ulid}/pages dan /pages/{pageUlid} (multipart).
 * `body` HTML dari text editor, disanitasi di sini sebelum divalidasi dan
 * disimpan. `slug` sengaja tidak diterima. Wewenang dan paket di controller.
 */
class SavePageRequest extends FormRequest
{
    private const MAX_BODY = 50000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $body = $this->input('body');

        // Yang kelewat panjang tidak dibersihkan dulu, langsung ditolak `max`.
        if (! is_string($body) || mb_strlen($body) > self::MAX_BODY) {
            return;
        }

        $clean = Purify::config('articles')->clean($body);
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Editor kosong mengirim `<p></p>`: tag tanpa teks sama dengan kosong.
        $this->merge(['body' => preg_match('/[^\s\x{00A0}]/u', $text) ? $clean : '']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Pendek: judulnya juga menjadi menu di profil.
            'title' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
            'image' => ['sometimes', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul wajib diisi.',
            'title.max' => 'Judul maksimal 60 karakter.',
            'body.required' => 'Isi halaman wajib diisi.',
            'body.max' => 'Isi halaman terlalu panjang.',
            'image.max' => 'Ukuran berkas maksimal 10MB.',
            'image.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF).',
            'image.*' => 'Gambar gagal diunggah. Coba lagi.',
        ];
    }
}
