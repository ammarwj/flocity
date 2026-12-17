<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi urutan ulang galeri. Bentuk dan batas PERSIS
 * `Catalog\ReorderRequest` (Phase 4 Tahap 2) — kepemilikan tiap
 * `media_ulid` (apakah `media_files` itu melekat ke `entity_media`
 * milik entitas yang sama dengan `{ulid}` di route) TIDAK diperiksa di
 * sini, ditegakkan controller SEBELUM transaksi database jalan (lihat
 * `EntityMediaController::reorder()`).
 *
 * `max:200` + `distinct` — pelajaran audit keamanan 2026-12-11 pada
 * `catalog/reorder`: array tanpa batas ukuran dan tanpa keunikan
 * adalah DoS semurah satu request (5.000 baris dalam satu
 * transaction). 200 dipilih di atas batas `gallery_max_photos`
 * tertinggi di `PlanSeeder` (100) — urutan ulang yang sah tidak pernah
 * menyebut lebih banyak foto daripada yang boleh dimiliki entitas, dan
 * angkanya sengaja tidak dibaca dari paket (CLAUDE.md "nol nama
 * paket" — nol pembacaan paket di Form Request).
 */
class ReorderEntityMediaRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.media_ulid' => ['required', 'string', 'distinct'],
            'items.*.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Daftar urutan wajib diisi.',
            'items.max' => 'Daftar urutan terlalu panjang (maksimal 200 foto).',
            'items.*.media_ulid.distinct' => 'Satu foto hanya boleh disebut sekali dalam satu urutan.',
            'items.*.media_ulid.required' => 'Setiap baris urutan wajib menyebut foto.',
            'items.*.sort_order.required' => 'Setiap baris urutan wajib menyebut posisi.',
        ];
    }
}
