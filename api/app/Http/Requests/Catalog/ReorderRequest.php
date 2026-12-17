<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi urutan ulang katalog. Bentuknya array `{item_ulid,
 * sort_order}` — kepemilikan tiap `item_ulid` (apakah milik entitas
 * yang sama dengan `{ulid}` di route) TIDAK diperiksa di sini, karena
 * Form Request tidak punya akses pasti ke Entity yang sudah resolve.
 * Itu ditegakkan controller SEBELUM transaksi database jalan — lihat
 * `EntityCatalogController::reorder()`.
 */
class ReorderRequest extends FormRequest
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
            /*
             * `max:200` + `distinct` (audit keamanan 2026-12-11).
             * Sebelumnya array ini TANPA batas ukuran dan TANPA
             * keunikan: `items` berisi 5.000 baris yang semuanya
             * menyebut SATU ulid yang sah dibalas 204 sesudah 4,6
             * detik dan 5.000 `UPDATE` di dalam satu transaction —
             * satu operator ber-izin katalog menahan transaction dan
             * satu worker PHP semurah satu request, di route yang
             * (sebelum audit ini) tidak punya rate limit sama sekali.
             *
             * 200 dipilih di atas batas katalog tertinggi yang ada di
             * `PlanSeeder` (`catalog_max_items` 100) — urutan ulang
             * yang sah tidak pernah menyebut lebih banyak item
             * daripada yang boleh dimiliki entitas, dan angkanya
             * sengaja tidak dibaca dari paket: ini batas bentuk
             * request, bukan batas fitur (CLAUDE.md "nol nama paket"
             * tetap berlaku — nol pembacaan paket di Form Request).
             */
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.item_ulid' => ['required', 'string', 'distinct'],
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
            'items.max' => 'Daftar urutan terlalu panjang (maksimal 200 item).',
            'items.*.item_ulid.distinct' => 'Satu item hanya boleh disebut sekali dalam satu urutan.',
            'items.*.item_ulid.required' => 'Setiap baris urutan wajib menyebut item.',
            'items.*.sort_order.required' => 'Setiap baris urutan wajib menyebut posisi.',
        ];
    }
}
