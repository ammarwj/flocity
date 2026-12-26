<?php

namespace App\Http\Requests\Entity;

use App\Http\Requests\Concerns\AddsUrlScheme;
use App\Support\DisplayTime;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/entities/{ulid}/promo (multipart). Batas dan jenis gambar sama
 * dengan `StoreEntityMediaRequest`. Wewenang dan paket di controller.
 */
class SavePromoRequest extends FormRequest
{
    use AddsUrlScheme;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->addUrlScheme('url');

        // Multipart mengirim isian kosong sebagai string kosong.
        if ($this->input('url') === '') {
            $this->merge(['url' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:starts_on',
                'after_or_equal:'.DisplayTime::today()->toDateString(),
            ],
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
            'title.max' => 'Judul maksimal 80 karakter.',
            'url.url' => 'Tautan tidak valid. Contoh: https://tokosaya.com/promo',
            'starts_on.*' => 'Tanggal mulai wajib diisi.',
            'ends_on.required' => 'Tanggal selesai wajib diisi.',
            'ends_on.date_format' => 'Tanggal selesai wajib diisi.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai atau sudah lewat.',
            'image.max' => 'Ukuran berkas maksimal 10MB.',
            'image.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF).',
            'image.*' => 'Gambar gagal diunggah. Coba lagi.',
        ];
    }
}
