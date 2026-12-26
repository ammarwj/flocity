<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/entities/{ulid}/cta: tombol khusus di kepala profil publik.
 * Wewenang di `EntityPolicy::update()`, paket di controller.
 */
class UpdateCustomCtaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** "tokosaya.com/pesan" diterima: orang jarang mengetik `https://`. */
    protected function prepareForValidation(): void
    {
        $url = $this->input('url');

        if (! is_string($url)) {
            return;
        }

        $url = trim($url);

        // Tidak ada `:` sebelum `/` pertama berarti tidak ada skema. Skema lain
        // (`javascript:`, `data:`) dibiarkan apa adanya supaya DITOLAK di bawah.
        if ($url !== '' && preg_match('/^[^\/:?#]+\.[^\/:?#]+([\/?#]|$)/', $url) === 1) {
            $url = 'https://'.$url;
        }

        $this->merge(['url' => $url]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Pendek: tombolnya satu baris di layar ponsel.
            'label' => ['required', 'string', 'max:30'],
            // Dipasang mentah sebagai `href` di profil publik, jadi skemanya
            // dibatasi eksplisit (lihat `ValidatesCatalogCta`).
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required' => 'Teks tombol wajib diisi.',
            'label.max' => 'Teks tombol maksimal 30 karakter.',
            'url.required' => 'Tautan wajib diisi.',
            'url.url' => 'Tautan tidak valid. Contoh: https://tokosaya.com/pesan',
        ];
    }
}
