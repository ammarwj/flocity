<?php

namespace App\Http\Requests\Article;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi tambah artikel. Otorisasi (keanggotaan + `entity.articles.manage`)
 * dilakukan controller lewat Policy — pola yang sama dengan
 * `Catalog\StoreRequest`.
 *
 * SENGAJA TIDAK menerima `slug`, `status`, `published_at`, maupun
 * `cover_media_id` di sini — bukan kelupaan:
 * - `slug` dibuat SEKALI oleh `EntityArticleSlugService`
 *   (docs/phase4-progress.md §0.4), tidak pernah dari payload klien.
 * - `status`/`published_at` SATU-SATUNYA penulisnya
 *   `EntityArticlePublishingService` (§0.4) — menerimanya di sini
 *   adalah jalur terbit tanpa izin `entity.articles.publish`, pelajaran
 *   Phase 3 §0.1.
 * - `cover_media_id` HANYA ditulis `EntityArticleController::image()`
 *   sesudah berkasnya sungguhan dikonversi & diverifikasi ada di R2 —
 *   menerimanya di sini membuka jalur menempelkan `media_file_id`
 *   SIAPA PUN (termasuk milik entitas lain) ke artikel tanpa pernah
 *   lewat unggahan.
 *
 * `body` disanitasi SERVER lewat `Purify::config('articles')` di
 * controller — bukan di sini, karena sanitasi bukan validasi bentuk
 * (nilainya tetap valid secara tipe, isinya yang perlu dibersihkan).
 */
class StoreRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:500'],
            // 50000 karakter — cukup longgar untuk artikel panjang,
            // cukup sempit untuk mencegah payload JSONB/teks raksasa
            // yang jadi jalur 500/DoS murah (pelajaran Phase 2/3: kolom
            // teks tanpa batas menerima payload megabyte dari siapa
            // pun yang sudah login).
            'body' => ['required', 'string', 'max:50000'],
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
