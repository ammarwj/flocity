<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Buat paket baru (docs/phase2-progress.md Tahap 3). Hanya kolom
 * `plans` — fitur/batas ditambahkan sesudahnya lewat
 * `PUT /admin/plans/{plan}/features` (`SyncPlanFeaturesRequest`), bukan
 * di sini. `is_default` boleh dikirim `true`: `PlanConfigurationService`
 * yang menangani pemindahan `is_default` dari paket lama dalam satu
 * transaction (CLAUDE.md tugas #7).
 */
class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: PlanPolicy::create(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:255', 'unique:plans,slug'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Rupiah penuh BIGINT, bukan sen (konvensi ERD).
            'price_monthly' => ['required', 'integer', 'min:0'],
            'price_yearly' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
