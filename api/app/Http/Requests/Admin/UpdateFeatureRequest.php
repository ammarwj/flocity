<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Ubah feature key (docs/phase2-progress.md Tahap 1 catatan
 * `FeatureSeeder`, Tahap 3). `key` TIDAK boleh diubah di sini —
 * mengganti key memutus hubungan ke `plan_features` yang sudah ada
 * dan `FeatureResolver` yang membacanya. Hanya `name`, `type`, `unit`
 * milik admin.
 */
class UpdateFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: PlanPolicy::update() dipakai ulang untuk fitur, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'in:boolean,limit'],
            'unit' => ['nullable', 'string', 'max:50'],
        ];
    }
}
