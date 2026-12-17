<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi ubah keterangan (`caption`) satu foto. `PUT` di sini TIDAK
 * mengganti berkas/urutan — ganti berkas lewat upload baru (Phase 1),
 * ganti urutan lewat `ReorderEntityMediaRequest`. Satu endpoint, satu
 * tanggung jawab.
 *
 * `max:500` SAMA dengan batas `caption` di `StoreEntityMediaRequest` —
 * satu angka, bukan dua sumber kebenaran untuk kolom yang sama. Tanpa
 * batas ini, keterangan ikut dikembalikan MENTAH ke setiap pemanggil
 * `/api/directory` anonim lewat `EntityPublicResource::gallery` —
 * pembesaran payload publik yang dikendalikan pemilik entitas, kelas
 * temuan yang sama dengan `description` katalog (audit 2026-12-11).
 */
class UpdateEntityMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Otorisasi keanggotaan + izin entity.gallery.manage dilakukan
        // controller via Policy — lihat EntityMediaController::update().
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'caption' => ['required', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'caption.max' => 'Keterangan maksimal 500 karakter.',
            'caption.string' => 'Keterangan harus berupa teks.',
        ];
    }
}
