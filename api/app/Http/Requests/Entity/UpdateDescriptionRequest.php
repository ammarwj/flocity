<?php

namespace App\Http\Requests\Entity;

use App\Http\Requests\Concerns\SanitizesRichBody;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/entities/{ulid}/description. `body` HTML dari text editor,
 * disanitasi `SanitizesRichBody`. Wewenang dan paket di controller.
 */
class UpdateDescriptionRequest extends FormRequest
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
        // Lebih pendek dari sub halaman: tampil utuh di profil, di atas galeri.
        return ['body' => ['required', 'string', 'max:10000']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Deskripsi wajib diisi.',
            'body.max' => 'Deskripsi terlalu panjang.',
        ];
    }
}
