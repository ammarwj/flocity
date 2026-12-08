<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/entities/{ulid}/links (docs/api-contract.md §6). Menerima
 * daftar PENUH link sekaligus (replace, bukan patch satu-satu) — lebih
 * sederhana untuk form "kontak & media sosial" yang disunting sebagai
 * satu halaman, dan menghindari endpoint tambahan di luar GET/PUT yang
 * kontrak sudah tetapkan untuk resource ini.
 *
 * `type` dibatasi persis daftar `CHECK` constraint migration 000045 —
 * nilai di luar itu gagal di database dengan error yang tidak ramah
 * (422 generik dari constraint violation), validasi di sini mengubahnya
 * jadi pesan field yang jelas lebih dulu.
 */
class UpdateEntityLinksRequest extends FormRequest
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
            'links' => ['present', 'array', 'max:20'],
            'links.*.type' => [
                'required', 'string',
                'in:phone,whatsapp,email,website,instagram,facebook,tiktok,youtube,x',
            ],
            'links.*.value' => ['required', 'string', 'max:255'],
            'links.*.label' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'links.array' => 'Format data kontak tidak valid.',
            'links.*.type.required' => 'Jenis kontak wajib dipilih.',
            'links.*.type.in' => 'Jenis kontak tidak dikenal.',
            'links.*.value.required' => 'Nilai kontak wajib diisi.',
        ];
    }
}
