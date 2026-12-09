<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah feature key baru (docs/phase2-progress.md Tahap 3). `key`
 * adalah satu-satunya hal yang `FeatureResolver` baca saat runtime —
 * sekali dibuat, tidak diubah lewat `UpdateFeatureRequest` (mengganti
 * key memutus hubungan ke `plan_features` yang sudah ada).
 */
class StoreFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: PlanPolicy::create() dipakai ulang untuk fitur, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:255', 'unique:features,key'],
            'name' => ['required', 'string', 'max:255'],
            // ERD §5 — hanya dua tipe (CLAUDE.md tugas #6).
            'type' => ['required', 'string', 'in:boolean,limit'],
            'unit' => ['nullable', 'string', 'max:50'],
        ];
    }
}
