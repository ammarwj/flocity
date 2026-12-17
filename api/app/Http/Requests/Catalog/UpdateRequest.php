<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validasi ubah item katalog. Lihat catatan `StoreRequest` — bentuk
 * aturan sama, seluruhnya `sometimes` karena `PUT` di sini dipakai
 * sebagai update parsial.
 */
class UpdateRequest extends FormRequest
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
            'type' => ['sometimes', 'string', 'in:product,service'],
            'name' => ['sometimes', 'string', 'max:255'],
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
            'type.in' => 'Jenis item harus produk atau layanan.',
            'price.integer' => 'Harga harus berupa angka.',
            'price.min' => 'Harga tidak boleh negatif.',
            'cta.array' => 'Format tombol aksi tidak valid.',
        ];
    }
}
