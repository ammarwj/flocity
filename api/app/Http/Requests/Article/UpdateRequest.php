<?php

namespace App\Http\Requests\Article;

use App\Http\Requests\Concerns\SanitizesRichBody;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi ubah artikel. Lihat catatan `StoreRequest` — alasan
 * `slug`/`status`/`published_at`/`cover_media_id` sengaja tidak ada di
 * sini berlaku sama persis. `PUT` di sini update parsial, seluruhnya
 * `sometimes`.
 */
class UpdateRequest extends FormRequest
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
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'required', 'string', 'max:'.self::MAX_BODY],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul artikel wajib diisi.',
            'body.required' => 'Isi artikel wajib diisi.',
            'body.max' => 'Isi artikel terlalu panjang (maksimal 50.000 karakter).',
        ];
    }
}
