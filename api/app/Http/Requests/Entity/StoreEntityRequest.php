<?php

namespace App\Http\Requests\Entity;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/entities (docs/api-contract.md §6). Otorisasi sesungguhnya
 * `EntityPolicy::create()` (siapapun yang login boleh membuat entitas) —
 * dicek di controller, bukan di sini, konsisten dengan pola
 * `StoreCategoryRequest` yang sudah ada.
 *
 * `agree_terms` TIDAK disimpan ke kolom apa pun — `entities` tidak
 * punya kolom untuk itu (bukan wilayah tugas ini untuk menambah kolom
 * ke tabel yang sudah ada, lihat docs/erd.md §12 urutan migration).
 * PRD §6.2 "Pengguna harus menyetujui ketentuan penggunaan..." ditegakkan
 * sebagai GERBANG VALIDASI: request tanpa `agree_terms: true` gagal di
 * sini dengan 422, tapi persetujuannya sendiri tidak punya jejak
 * audit permanen di Phase 1. Dicatat sebagai keputusan di laporan tugas.
 */
class StoreEntityRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            // Kategori diterima sebagai SLUG (kontrak §3: "Kategori, wilayah | slug / code"),
            // tidak pernah `category_id` BIGINT dari klien.
            'category' => ['required', 'string', Rule::exists('categories', 'slug')->where('is_active', true)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'agree_terms' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama entitas wajib diisi.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.exists' => 'Kategori tidak dikenal atau sudah tidak aktif.',
            'short_description.max' => 'Deskripsi singkat maksimal 500 karakter.',
            'agree_terms.required' => 'Anda harus menyetujui ketentuan penggunaan.',
            'agree_terms.accepted' => 'Anda harus menyetujui ketentuan penggunaan dan menyatakan berhak mengelola entitas ini.',
        ];
    }
}
