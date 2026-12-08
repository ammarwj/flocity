<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

/**
 * CLAUDE.md invarian "batas 10MB per berkas, ditegakkan SERVER" dan
 * "SVG ditolak". Dua aturan ini SATU-SATUNYA tempat ditegakkan untuk
 * upload galeri — `EntityMediaController` tidak mengulang pengecekan
 * ukuran/tipe sendiri, hanya memanggil `$this->validated()`.
 *
 * `max:10240` (KB) dihitung Laravel dari UKURAN BERKAS SUNGGUHAN yang
 * diterima server, bukan header `Content-Length` klien yang bisa
 * dipalsukan — melebihi batas berarti 422 di sini, request tidak
 * pernah sampai ke service konversi.
 *
 * `mimes:` bawaan Laravel menebak tipe dari ISI berkas via
 * `symfony/mime` (magic byte/fileinfo), bukan dari ekstensi nama file
 * yang dikirim klien — berkas teks di-rename jadi `.webp` akan gagal
 * di sini, dan SVG (yang terdeteksi `image/svg+xml`) tidak termasuk
 * daftar, jadi ditolak sebelum sempat didekode sebagai gambar raster.
 */
class StoreEntityMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Otorisasi keanggotaan + izin entity.gallery.manage dilakukan
        // controller via Policy (butuh Entity dari route, yang pada
        // titik FormRequest::authorize() belum pasti sudah di-resolve
        // tergantung urutan middleware) — lihat
        // EntityMediaController::store().
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:10240',
                'mimes:jpg,jpeg,png,webp,gif',
            ],
            'collection' => ['sometimes', 'string', 'in:logo,cover,gallery'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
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
            'collection.in' => 'Jenis galeri tidak dikenal.',
        ];
    }
}
