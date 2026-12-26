<?php

namespace App\Http\Requests\Entity;

use App\Http\Requests\Concerns\SanitizesRichBody;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/entities/{ulid}/pages dan /pages/{pageUlid} (multipart).
 * `body` HTML dari text editor, disanitasi `SanitizesRichBody`. `slug` sengaja tidak diterima. Wewenang dan paket di controller.
 */
class SavePageRequest extends FormRequest
{
    use SanitizesRichBody;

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
