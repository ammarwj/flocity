<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/settings/branding/{asset}. Batas sama dengan banner
 * iklan (`StoreAdvertisementImageRequest`): `max:10240` KB dari ukuran
 * berkas sungguhan, `mimes:` membaca ISI berkas, SVG ditolak. Hasilnya
 * tetap dikonversi WebP oleh `ImageConversionService`.
 *
 * Favicon wajib persegi: ikon tab dan layar beranda ponsel selalu
 * persegi, dan memotong atau memberi bingkai otomatis berarti server
 * menebak bagian mana yang penting. Lebih jujur menolak dengan pesan
 * yang jelas.
 */
class StoreSiteBrandingImageRequest extends FormRequest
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
        $rules = ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'];

        $rules[] = $this->route('asset') === 'favicon'
            ? 'dimensions:ratio=1,min_width=48'
            : 'dimensions:min_height=32';

        return ['file' => $rules];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas gambar wajib diunggah.',
            'file.max' => 'Ukuran berkas maksimal 10MB.',
            'file.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF). SVG tidak diterima.',
            'file.dimensions' => $this->route('asset') === 'favicon'
                ? 'Favicon harus persegi (lebar sama dengan tinggi), minimal 48 x 48 piksel.'
                : 'Tinggi logo minimal 32 piksel.',
        ];
    }
}
