<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST .../subscription/downgrade` (docs/phase2-progress.md Tahap 5).
 * Pola sama dengan `StoreCheckoutRequest`: paket dirujuk lewat `ulid`,
 * bukan primary key auto-increment maupun `slug`/`name` (CLAUDE.md
 * "tidak ada nama paket di dalam kode").
 */
class StoreDowngradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: SubscriptionPolicy::subscribe(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan' => [
                'required',
                'string',
                Rule::exists('plans', 'ulid')->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plan.required' => 'Pilih paket tujuan penurunan.',
            'plan.exists' => 'Paket yang dipilih tidak tersedia.',
        ];
    }
}
