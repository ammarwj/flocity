<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah paket (docs/phase2-progress.md Tahap 3). `is_default` boleh
 * diubah jadi `true`: `PlanConfigurationService` menangani pemindahan
 * `is_default` dari paket lama dalam satu transaction supaya partial
 * unique index tidak pernah dilanggar (CLAUDE.md tugas #7) —
 * bukan trigger database diam-diam.
 */
class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: PlanPolicy::update(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $plan = $this->route('plan');
        $currentSlug = is_string($plan) ? $plan : $plan?->slug;

        return [
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('plans', 'slug')->ignore($currentSlug, 'slug')],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price_monthly' => ['sometimes', 'integer', 'min:0'],
            'price_yearly' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
