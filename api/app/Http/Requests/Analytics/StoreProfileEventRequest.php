<?php

namespace App\Http\Requests\Analytics;

use App\Services\ProfileEventService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ingest kejadian profil — PUBLIK, jadi bentuknya dikunci ketat:
 * `type` dari daftar tertutup (`form`/`qr_download` sengaja TIDAK ada —
 * itu kejadian server), `referrer` string pendek. Field lain di payload
 * (termasuk `entity_id`, `visitor_hash`, `occurred_at`) tidak dibaca
 * sama sekali: controller hanya memakai `validated()`.
 */
class StoreProfileEventRequest extends FormRequest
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
            'type' => ['required', 'string', Rule::in(ProfileEventService::INGEST_TYPES)],
            'referrer' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Jenis kejadian wajib diisi.',
            'type.in' => 'Jenis kejadian tidak dikenal.',
        ];
    }
}
