<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validasi tambah item katalog. Otorisasi (keanggotaan +
 * `entity.catalog.manage`) dilakukan controller lewat Policy — lihat
 * catatan di `EntityMediaController`/`StoreEntityMediaRequest`, pola
 * yang sama dipakai ulang di sini.
 *
 * `price` wajib integer >= 0 — array/string/negatif adalah 422, BUKAN
 * 500 (pelajaran Phase 2: input yang penyerang kendalikan membocorkan
 * isi perut aplikasi kalau sampai ke query/service tanpa validasi).
 *
 * `cta` adalah JSONB BEBAS secara skema database, tapi divalidasi
 * dengan WHITELIST key DAN whitelist skema URL lewat
 * `ValidatesCatalogCta` — menerima JSONB tanpa batas adalah jalur 500
 * lain yang sudah pernah terjadi di Phase 2/3.
 *
 * `description` DIBATASI `max:5000` (audit keamanan 2026-12-11).
 * Sebelumnya tanpa batas sama sekali: satu pemilik entitas yang
 * mendaftar sendiri bisa menyimpan 2.000.000 karakter per item (terbukti
 * lewat HTTP, 201) dan item itu dikembalikan MENTAH ke SETIAP pemanggil
 * `GET /api/directory` yang anonim — pembesaran payload publik yang
 * dikendalikan penyerang, bukan sekadar baris besar di database.
 */
class StoreRequest extends FormRequest
{
    use ValidatesCatalogCta;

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
            'type' => ['required', 'string', 'in:product,service'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'price_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_available' => ['sometimes', 'boolean'],
            ...$this->ctaRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateCta($v));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Jenis item wajib diisi (produk atau layanan).',
            'type.in' => 'Jenis item harus produk atau layanan.',
            'name.required' => 'Nama item wajib diisi.',
            'price.integer' => 'Harga harus berupa angka.',
            'price.min' => 'Harga tidak boleh negatif.',
            'cta.array' => 'Format tombol aksi tidak valid.',
        ];
    }
}
