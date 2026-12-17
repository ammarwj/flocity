<?php

namespace App\Http\Requests\Form;

use App\Models\FormField;
use App\Rules\NoNulByte;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Susunan seluruh field formulir dalam satu panggilan.
 *
 * `type` adalah daftar tertutup (`FormField::TYPES`) yang SAMA dengan
 * `CHECK` database — `file` TIDAK ada (keputusan user 2026-12-10,
 * §0.0a), jadi `type: "file"` berakhir 422 di sini, bukan 500 dari
 * constraint dan bukan diterima lalu tak bisa dirender.
 *
 * `options` divalidasi bentuknya: daftar string, maksimal 20 elemen,
 * tiap elemen ≤100 karakter, dan kunci tak dikenal pada item DITOLAK —
 * kolom JSONB tanpa batas menerima payload megabyte (pelajaran Phase 2
 * Tahap 4 dan Phase 3 Tahap 3).
 */
class SyncFieldsRequest extends FormRequest
{
    private const ITEM_KEYS = ['id', 'type', 'label', 'help_text', 'is_required', 'options'];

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
            // Batas keras sebelum gerbang paket: payload ribuan item tidak
            // sampai ke loop validasi per item.
            'fields' => ['present', 'array', 'max:100'],
            'fields.*' => ['array'],
            'fields.*.id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'fields.*.type' => ['required', 'string', Rule::in(FormField::TYPES)],
            'fields.*.label' => ['required', 'string', 'max:150', new NoNulByte],
            'fields.*.help_text' => ['sometimes', 'nullable', 'string', 'max:255', new NoNulByte],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.options' => ['sometimes', 'nullable', 'array', 'max:20'],
            'fields.*.options.*' => ['string', 'max:100', 'distinct', new NoNulByte],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('fields', []) as $i => $item) {
                if (! array_is_list((array) $this->input('fields', []))) {
                    $validator->errors()->add('fields', 'Susunan field harus berupa daftar.');

                    return;
                }

                $unknown = array_diff(array_keys($item), self::ITEM_KEYS);
                if ($unknown !== []) {
                    $validator->errors()->add("fields.{$i}", 'Field berisi isian yang tidak dikenal.');

                    continue;
                }

                $needsOptions = in_array($item['type'], FormField::OPTION_TYPES, true);
                $options = $item['options'] ?? null;

                if ($needsOptions && (! is_array($options) || count($options) < 2 || ! array_is_list($options))) {
                    $validator->errors()->add("fields.{$i}.options", 'Pilihan wajib diisi, minimal dua pilihan.');
                }

                if (! $needsOptions && $options !== null) {
                    $validator->errors()->add("fields.{$i}.options", 'Jenis isian ini tidak memakai pilihan.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fields.present' => 'Susunan field wajib dikirim.',
            'fields.max' => 'Terlalu banyak field.',
            'fields.*.type.in' => 'Jenis isian tidak dikenal.',
            'fields.*.type.required' => 'Jenis isian wajib dipilih.',
            'fields.*.label.required' => 'Label isian wajib diisi.',
            'fields.*.label.max' => 'Label terlalu panjang (maksimal 150 karakter).',
            'fields.*.options.max' => 'Pilihan maksimal 20.',
            'fields.*.options.*.max' => 'Satu pilihan maksimal 100 karakter.',
            'fields.*.options.*.distinct' => 'Pilihan tidak boleh sama.',
        ];
    }
}
