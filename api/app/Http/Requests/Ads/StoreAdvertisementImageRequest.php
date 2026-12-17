<?php

namespace App\Http\Requests\Ads;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/advertisements/{ulid}/image. Dua aturan ini SATU-SATUNYA
 * tempat batas banner iklan ditegakkan, sama dengan
 * `StoreEntityMediaRequest`: `max:10240` KB dihitung dari ukuran
 * berkas sungguhan, `mimes:` membaca ISI berkas (bukan ekstensi), SVG
 * ditolak. Hasilnya tetap dikonversi WebP oleh `ImageConversionService`.
 */
class StoreAdvertisementImageRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas banner wajib diunggah.',
            'file.max' => 'Ukuran berkas maksimal 10MB.',
            'file.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF). SVG tidak diterima.',
        ];
    }
}
