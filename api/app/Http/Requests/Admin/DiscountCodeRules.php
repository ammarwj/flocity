<?php

namespace App\Http\Requests\Admin;

use App\Models\DiscountCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Aturan isian kode diskon yang sama untuk buat dan ubah. `code` hanya
 * ada di buat: kode yang sudah dibagikan ke pembeli tidak berganti nama.
 */
final class DiscountCodeRules
{
    /**
     * @return array<string, mixed>
     */
    public static function editable(bool $partial): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'description' => ['nullable', 'string', 'max:255'],
            'type' => [$required, 'string', Rule::in(['percent', 'amount'])],
            // Batas atas nominal: Rp100 juta, jauh di atas harga paket mana
            // pun. Persen dibatasi 100 di `after()` karena bergantung `type`.
            'value' => [$required, 'integer', 'min:1', 'max:100000000'],
            'billing_period' => ['nullable', 'string', Rule::in(['monthly', 'yearly'])],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
            'plans' => ['sometimes', 'array', 'max:50'],
            'plans.*' => ['string', 'distinct', Rule::exists('plans', 'ulid')],
        ];
    }

    /**
     * Persen <= 100 dan berakhir > mulai, terhadap gabungan nilai baru dan
     * nilai tersimpan (`$current`, NULL saat membuat). Mengubah `type` saja
     * ke persen pada kode nominal 50.000 tidak boleh lolos, begitu juga
     * memajukan `ends_at` saja ke sebelum `starts_at` yang tersimpan.
     */
    public static function crossFieldCheck(FormRequest $request, Validator $validator, ?DiscountCode $current): void
    {
        $pick = fn (string $key) => $request->exists($key) ? $request->input($key) : $current?->{$key};

        if ($pick('type') === 'percent' && (int) $pick('value') > 100) {
            $validator->errors()->add('value', 'Potongan persentase maksimal 100.');
        }

        $starts = $pick('starts_at');
        $ends = $pick('ends_at');
        if ($starts !== null && $ends !== null && ! $validator->errors()->hasAny(['starts_at', 'ends_at'])
            && Carbon::parse($ends)->lessThanOrEqualTo(Carbon::parse($starts))) {
            $validator->errors()->add('ends_at', 'Tanggal berakhir harus sesudah tanggal mulai.');
        }
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'code.required' => 'Isi kode diskon.',
            'code.regex' => 'Kode hanya huruf, angka, dan tanda hubung, 3 sampai 32 karakter.',
            'code.unique' => 'Kode ini sudah dipakai kode diskon lain.',
            'type.in' => 'Jenis potongan harus persentase atau nominal.',
            'value.min' => 'Besar potongan minimal 1.',
            'value.max' => 'Besar potongan terlalu besar.',
            'max_redemptions.min' => 'Kuota minimal 1, atau kosongkan untuk tanpa batas.',
            'plans.*.exists' => 'Paket yang dipilih tidak ditemukan.',
        ];
    }
}
